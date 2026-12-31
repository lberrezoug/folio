<?php

namespace App\Support\Api;

use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Mission;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Companies, contacts, draft contracts and missions written by the API: origin, activity log, and changes
 * that never overwrite what someone else typed in the meantime.
 */
final class ApiRecords
{
    /**
     * Gives a new record the identifier of its reference and the name of the token.
     *
     * @template TRecord of Company|Contact|Contract|Mission
     *
     * @param  TRecord  $record
     * @return TRecord
     */
    public function create(ApiToken $token, string $publicId, Company|Contact|Contract|Mission $record): Company|Contact|Contract|Mission
    {
        $record->forceFill(['public_id' => $publicId, 'api_token_name' => $token->name])->save();
        $this->log($token, $record, 'api record created', 'Fiche créée par l\'API');

        return $record;
    }

    /**
     * @template TRecord of Company|Contact|Contract|Mission
     *
     * @param  TRecord  $record
     * @param  string  $seen  "revision" the client read before preparing the change
     * @param  array<string, mixed>  $changes
     * @param  Closure(TRecord): void|null  $guard  refuses a record in the wrong state
     * @return TRecord
     */
    public function change(ApiToken $token, Company|Contact|Contract|Mission $record, string $seen, array $changes, ?Closure $guard = null): Company|Contact|Contract|Mission
    {
        return DB::transaction(function () use ($token, $record, $seen, $changes, $guard): Company|Contact|Contract|Mission {
            // Again under the lock: the owner may have deleted or withdrawn it since it was found.
            $companyId = $record instanceof Company ? $record->id : $record->company_id;
            $company = Company::query()->lockForUpdate()->find($companyId);
            /** @var TRecord|null $current */
            $current = $record instanceof Company ? $company : $record->newQuery()->lockForUpdate()->find($record->getKey());

            if ($company === null || ! $company->isSharedByApi() || $current === null) {
                ApiResponse::abort(404, 'not_found', 'Not found.');
            }

            if ($guard !== null) {
                $guard($current);
            }

            if (! hash_equals(ApiRevision::of($current), $seen)) {
                ApiResponse::abort(409, 'changed_since', 'This record changed since the revision you sent. Read it again.');
            }

            $current->fill($changes);

            if ($current->isDirty()) {
                $fields = array_keys($current->getDirty());
                $current->save();
                // Names only: some of these values are encrypted in the database.
                $this->log($token, $current, 'api record changed', 'Fiche modifiée par l\'API', ['fields' => array_values(array_diff($fields, ['email_hash']))]);
            }

            return $current;
        });
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function log(ApiToken $token, Company|Contact|Contract|Mission $record, string $event, string $description, array $details = []): void
    {
        activity('crm')->performedOn($record)->causedByAnonymous()->event($event)
            ->withProperties(['token_id' => $token->id, 'token' => $token->name, ...$details])
            ->log($description);
    }
}
