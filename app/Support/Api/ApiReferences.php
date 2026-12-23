<?php

namespace App\Support\Api;

use App\Models\ApiReference;
use App\Models\ApiToken;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Makes a creation repeatable: one record per external reference, whatever the number of
 * requests, even simultaneous ones.
 */
final class ApiReferences
{
    public const QUOTE = 'quote';

    public const MISSION = 'mission';

    public const INVOICE = 'invoice';

    public const COMPANY = 'company';

    public const CONTACT = 'contact';

    public const CONTRACT = 'contract';

    public const PAYMENT = 'payment';

    /** One e-mail of a quote: no record of its own, the target is the quote. */
    public const SENDING = 'quote_send';

    private const ATTEMPTS = 5;

    /**
     * @template TResult
     *
     * @param  Closure(string, string|null): TResult  $existing  given the identifier of the record created earlier, and the target of that request
     * @param  Closure(string): TResult  $create  given the identifier the new record must take; runs in a transaction
     * @param  string|null  $target  public identifier of the record the request is about, when nothing else tells
     * @return TResult
     */
    public function once(string $type, string $reference, ApiToken $token, Closure $existing, Closure $create, ?string $target = null): mixed
    {
        $known = $this->find($type, $reference);

        if ($known !== null) {
            return $existing($known->public_id, $known->target);
        }

        try {
            return DB::transaction(function () use ($type, $reference, $token, $create, $target): mixed {
                $publicId = (string) Str::uuid();
                // First: a simultaneous request waits here, then fails on the unique index.
                (new ApiReference)->forceFill([
                    'type' => $type, 'reference' => $reference, 'public_id' => $publicId, 'token_name' => $token->name, 'target' => $target,
                ])->save();

                return $create($publicId);
            }, self::ATTEMPTS);
        } catch (UniqueConstraintViolationException $exception) {
            $known = $this->find($type, $reference) ?? throw $exception;

            return $existing($known->public_id, $known->target);
        }
    }

    private function find(string $type, string $reference): ?ApiReference
    {
        return ApiReference::query()->where('type', $type)->where('reference', $reference)->first();
    }
}
