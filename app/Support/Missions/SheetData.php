<?php

namespace App\Support\Missions;

use App\Enums\MissionSheetKind;
use App\Support\PlainText;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Closed schema of the JSON data of a mission sheet, one per kind. Unknown keys are refused,
 * text is plain text without control characters, every error is reported at once.
 */
final class SheetData
{
    /**
     * @param  array<array-key, mixed>  $data
     *
     * @throws ValidationException
     */
    public static function validate(MissionSheetKind $kind, array $data): void
    {
        $rules = self::rules($kind);

        $unknown = array_diff(array_keys($data), array_map(fn (string $key): string => explode('.', $key)[0], array_keys($rules)));

        $validator = Validator::make($data, $rules, [], self::attributes($kind));
        $validator->after(function ($validator) use ($unknown): void {
            foreach ($unknown as $key) {
                $validator->errors()->add((string) $key, __('validation.prohibited', ['attribute' => (string) $key]));
            }
        });

        if ($validator->fails()) {
            throw new ValidationException($validator, null, 'data');
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(MissionSheetKind $kind): array
    {
        return match ($kind) {
            MissionSheetKind::Kickoff => [
                'main_contact' => self::line(255),
                'decision_maker' => self::line(255),
                'operational_contact' => self::line(255),
                'access_provided' => self::text(1000),
                'start_date' => self::date(),
                'planned_delivery_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
                'weekly_update' => self::line(120),
            ],
            MissionSheetKind::Delivery => [
                'delivered_on' => self::date(),
                'recipient' => self::line(255),
                'deliverables' => ['required', 'array', 'min:1', 'max:50'],
                'deliverables.*' => ['array:label,quantity'],
                'deliverables.*.label' => ['required', 'string', 'max:200', 'regex:'.PlainText::LINE],
                'deliverables.*.quantity' => self::line(30),
                'review_on' => self::date(),
                'acceptance_days' => ['nullable', 'integer', 'min:1', 'max:30'],
                'notes' => self::text(2000),
            ],
            MissionSheetKind::Closing => [
                'closed_on' => self::date(),
                'access_revoked' => ['nullable', 'boolean'],
                'data_deleted' => ['nullable', 'boolean'],
                'documents_handed' => ['nullable', 'boolean'],
                'review_held' => ['nullable', 'boolean'],
                'followup_sent' => ['nullable', 'boolean'],
                'followup_notes' => self::text(2000),
                'remarks' => self::text(2000),
            ],
        };
    }

    /**
     * @return array<string, string>
     */
    private static function attributes(MissionSheetKind $kind): array
    {
        $names = [];

        foreach (array_keys(self::rules($kind)) as $key) {
            $base = explode('.', $key)[0];
            $names[$key] = __('missions.sheets.fields.'.$kind->value.'.'.$base);
        }

        return $names;
    }

    /**
     * @return list<mixed>
     */
    private static function line(int $max): array
    {
        return ['nullable', 'string', 'max:'.$max, 'regex:'.PlainText::LINE];
    }

    /**
     * @return list<mixed>
     */
    private static function text(int $max): array
    {
        return ['nullable', 'string', 'max:'.$max, 'regex:'.PlainText::TEXT];
    }

    /**
     * @return list<mixed>
     */
    private static function date(): array
    {
        return ['nullable', 'date_format:Y-m-d'];
    }
}
