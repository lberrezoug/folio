<?php

namespace App\Support\Api;

use App\Actions\Missions\CreatePreparedMission;
use App\Enums\MissionStatus;
use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Enums\TaskStatus;
use App\Exceptions\MissionException;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use App\Settings\DocumentSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Everything the API may write: draft quotes, prepared missions, task states. Nothing here
 * issues, sends, accepts or deletes, and an existing document is never changed.
 */
final class ApiDrafts
{
    public function __construct(
        private readonly DocumentSettings $settings,
        private readonly CreatePreparedMission $createPrepared,
    ) {}

    /**
     * @param  list<array{description: string, quantity: string, unit: string, unit_price: string|null}>  $lines
     */
    public function quote(ApiToken $token, string $publicId, Company $company, ?Contact $contact, string $subject, array $lines): SalesDocument
    {
        $quote = new SalesDocument([
            'type' => SalesDocumentType::Quote,
            'company_id' => $company->id,
            'contact_id' => $contact?->id,
            'subject' => $subject,
            'payment_terms' => SalesDocument::defaultPaymentTerms($this->settings),
            'validity_days' => $this->settings->quote_validity_days,
        ]);
        $quote->forceFill(['public_id' => $publicId, 'api_token_name' => $token->name])->save();

        foreach ($lines as $line) {
            $quote->lines()->create($line);
        }

        $this->log($token, $quote, 'api draft created', 'Devis brouillon créé par l\'API');

        return $quote->refresh();
    }

    /**
     * Prepares the mission of a quote. When the quote is already accepted, the mission is
     * created at once, unless the user has already created one by hand.
     *
     * @param  list<string>  $tasks
     */
    public function mission(ApiToken $token, string $publicId, SalesDocument $quote, string $title, array $tasks): PreparedMission|Mission
    {
        // Locked: the quote may be accepted or refused at this very moment.
        $current = SalesDocument::query()->lockForUpdate()->findOrFail($quote->id);

        if ($current->status === SalesDocumentStatus::Refused) {
            ApiResponse::abort(409, 'invalid_state', 'This quote was refused.');
        }

        $missions = Mission::query()->where('sales_document_id', $current->id);

        if (PreparedMission::query()->where('sales_document_id', $current->id)->exists() || (clone $missions)->whereNotNull('api_token_name')->exists()) {
            ApiResponse::abort(409, 'invalid_state', 'A mission is already prepared for this quote.');
        }

        $prepared = new PreparedMission([
            'title' => $title,
            'tasks' => array_map(fn (string $task): array => ['id' => (string) Str::uuid(), 'title' => $task], $tasks),
        ]);
        $prepared->forceFill(['sales_document_id' => $current->id, 'public_id' => $publicId, 'api_token_name' => $token->name])->save();
        $this->log($token, $current, 'api mission prepared', 'Mission préparée par l\'API');

        if ($current->status !== SalesDocumentStatus::Accepted || $missions->exists()) {
            return $prepared;
        }

        try {
            return $this->createPrepared->handle($prepared) ?? $prepared;
        } catch (MissionException) {
            // Its message is for the panel. Nothing is kept: the reference stays free.
            ApiResponse::abort(409, 'invalid_state', 'Folio cannot create the mission of this quote: check the quote and its contact.');
        }
    }

    public function taskStatus(ApiToken $token, MissionTask $task, TaskStatus $status): MissionTask
    {
        return DB::transaction(function () use ($token, $task, $status): MissionTask {
            $mission = Mission::query()->lockForUpdate()->findOrFail($task->mission_id);
            $current = $mission->tasks()->findOrFail($task->id);

            if ($mission->api_token_name === null) {
                ApiResponse::abort(409, 'invalid_state', 'Only the tasks of a mission prepared through the API can be changed.');
            }

            if (in_array($mission->status, [MissionStatus::Closed, MissionStatus::Cancelled], true)) {
                ApiResponse::abort(409, 'invalid_state', 'This mission is closed or cancelled.');
            }

            if ($current->status !== $status) {
                $from = $current->status;
                $current->status = $status;
                $current->save();
                $this->log($token, $mission, 'api task changed', 'État d\'une tâche changé par l\'API', [
                    'task' => $current->title, 'from' => $from->value, 'to' => $status->value,
                ]);
            }

            return $current->setRelation('mission', $mission);
        });
    }

    /**
     * @param  array<string, string>  $details
     */
    private function log(ApiToken $token, Model $subject, string $event, string $description, array $details = []): void
    {
        activity('crm')->performedOn($subject)->causedByAnonymous()->event($event)
            ->withProperties(['token_id' => $token->id, 'token' => $token->name, ...$details])
            ->log($description);
    }
}
