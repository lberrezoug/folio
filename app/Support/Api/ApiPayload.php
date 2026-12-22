<?php

namespace App\Support\Api;

use App\Filament\Resources\Missions\MissionResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\ApiReference;
use App\Models\ApiRemoval;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use App\Support\Locales;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * What the API returns, field by field. A model is never serialised as a whole: a new column
 * stays inside Folio until it is listed here (and in docs/openapi.yaml).
 */
final class ApiPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function company(Company $company): array
    {
        return [
            'id' => $company->public_id,
            'legal_name' => $company->legal_name,
            'locale' => Locales::forClient($company->locale),
            ...self::dates($company),
        ];
    }

    /**
     * An anonymised contact keeps its identifier and loses everything about the person.
     *
     * @return array<string, mixed>
     */
    public static function contact(Contact $contact): array
    {
        $known = ! $contact->isAnonymized();

        return [
            'id' => $contact->public_id,
            'company_id' => $contact->company->public_id,
            'first_name' => $known ? $contact->first_name : null,
            'last_name' => $known ? $contact->last_name : null,
            'job_title' => $known ? $contact->job_title : null,
            'email' => $known ? $contact->email : null,
            'anonymized_at' => self::time($contact->anonymized_at),
            ...self::dates($contact),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function contract(Contract $contract): array
    {
        return [
            'id' => $contract->public_id,
            'company_id' => $contract->company->public_id,
            'type' => $contract->type->value,
            'reference' => $contract->number,
            'title' => $contract->title,
            'status' => $contract->status->value,
            'issued_on' => $contract->issued_on?->toDateString(),
            'signed_on' => $contract->signed_on?->toDateString(),
            'starts_on' => $contract->starts_on?->toDateString(),
            'ends_on' => $contract->ends_on?->toDateString(),
            ...self::dates($contract),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function mission(Mission $mission): array
    {
        return [
            'id' => $mission->public_id,
            'company_id' => $mission->company->public_id,
            'title' => $mission->title,
            'status' => $mission->status->value,
            'starts_on' => $mission->starts_on?->toDateString(),
            'planned_end_on' => $mission->planned_end_on?->toDateString(),
            'ended_on' => $mission->ended_on?->toDateString(),
            'external_reference' => $mission->apiReference?->reference,
            'url' => self::missionUrl($mission),
            ...self::dates($mission),
        ];
    }

    /**
     * Neither number nor amount: the state of the quote, and where to find it in Folio.
     *
     * @return array<string, mixed>
     */
    public static function quote(SalesDocument $quote): array
    {
        // The one waiting for the acceptance first, then the latest mission.
        $mission = $quote->preparedMission ?? $quote->missions->first();

        return [
            'id' => $quote->public_id,
            'company_id' => $quote->company->public_id,
            'subject' => $quote->subject,
            'status' => $quote->status->value,
            'external_reference' => $quote->apiReference?->reference,
            'url' => self::quoteUrl($quote),
            'mission' => $mission === null ? null : ['id' => $mission->public_id, 'state' => self::missionState($mission)],
            ...self::dates($quote),
        ];
    }

    /**
     * Answer to the preparation of a mission. The identifiers stay the same once the mission
     * is created.
     *
     * @return array<string, mixed>
     */
    public static function quoteMission(PreparedMission|Mission $mission): array
    {
        /** @var SalesDocument $quote */
        $quote = $mission->quote;
        $reference = ApiReference::query()->where('type', ApiReferences::MISSION)->where('public_id', $mission->public_id)->first();

        return [
            'id' => $mission->public_id,
            'quote_id' => $quote->public_id,
            'title' => $mission->title,
            'state' => self::missionState($mission),
            'external_reference' => $reference?->reference,
            // A preparation is shown on the page of its quote.
            'url' => $mission instanceof Mission ? self::missionUrl($mission) : self::quoteUrl($quote),
            'tasks' => $mission instanceof Mission
                ? $mission->tasks()->get()->map(fn (MissionTask $task): array => ['id' => $task->public_id, 'title' => $task->title, 'status' => $task->status->value])->all()
                : array_map(fn (array $task): array => [...$task, 'status' => 'todo'], $mission->tasks),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function task(MissionTask $task): array
    {
        return [
            'id' => $task->public_id,
            'mission_id' => $task->mission->public_id,
            'title' => $task->title,
            'status' => $task->status->value,
            'due_on' => $task->due_on?->toDateString(),
            'done_on' => $task->done_on?->toDateString(),
            ...self::dates($task),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function removal(ApiRemoval $removal): array
    {
        return [
            'type' => $removal->type,
            'id' => $removal->public_id,
            'reason' => $removal->reason,
            'removed_at' => self::time($removal->removed_at),
        ];
    }

    private static function missionState(PreparedMission|Mission $mission): string
    {
        return $mission instanceof Mission ? 'created' : 'prepared';
    }

    private static function missionUrl(Mission $mission): string
    {
        return MissionResource::getUrl('view', ['record' => $mission->id], panel: 'app');
    }

    private static function quoteUrl(SalesDocument $quote): string
    {
        return QuoteResource::getUrl('view', ['record' => $quote->id], panel: 'app');
    }

    /**
     * @return array{created_at: string|null, updated_at: string|null}
     */
    private static function dates(Model $record): array
    {
        return [
            'created_at' => self::time($record->getAttribute($record->getCreatedAtColumn())),
            'updated_at' => self::time($record->getAttribute($record->getUpdatedAtColumn())),
        ];
    }

    private static function time(?DateTimeInterface $time): ?string
    {
        return $time?->format(DateTimeInterface::ATOM);
    }
}
