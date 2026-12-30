<?php

namespace App\Support\Api;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Mission;
use BackedEnum;
use DateTimeInterface;
use Stringable;

/**
 * Fingerprint of what a client may change in a record. Sent with each read and required by each
 * change: it differs as soon as someone else changed one of these fields, which "updated_at",
 * exact to the second only, cannot promise. Keyed: it says nothing about the values.
 */
final class ApiRevision
{
    private const LENGTH = 32;

    public const PATTERN = '/\A[0-9a-f]{32}\z/';

    public static function of(Company|Contact|Contract|Mission $record): string
    {
        $fields = match (true) {
            $record instanceof Company => ['legal_name', 'legal_form', 'address', 'nif', 'rc', 'nis', 'locale'],
            $record instanceof Contact => ['first_name', 'last_name', 'job_title', 'email', 'phone', 'is_signatory', 'is_billing_contact', 'locale', 'company_id', 'anonymized_at'],
            $record instanceof Contract => ['title', 'starts_on', 'ends_on', 'amount', 'status'],
            $record instanceof Mission => ['title', 'status', 'starts_on', 'planned_end_on', 'ended_on', 'daily_rate'],
        };
        $values = array_map(fn (string $field): mixed => self::plain($record->getAttribute($field)), $fields);

        return substr(hash_hmac('sha256', (string) json_encode([$record->getAttribute('public_id'), ...$values]), 'folio-api-revision:'.config('app.key')), 0, self::LENGTH);
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            $value instanceof Stringable => (string) $value,
            default => $value,
        };
    }
}
