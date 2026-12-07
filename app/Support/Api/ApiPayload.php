<?php

namespace App\Support\Api;

use App\Models\ApiRemoval;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Mission;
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
            ...self::dates($mission),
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
