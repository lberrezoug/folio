<?php

namespace App\Support\Crm;

use App\Support\PlainText;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Closed schema of the minutes of a meeting (JSON of an interaction): unknown keys refused, plain text
 * without control characters (no line break in a single-line field, which ends up in a list),
 * every error reported at once.
 */
final class MeetingMinutesData
{
    /**
     * What the form sends is full of empty values: blank texts, empty rows. They are removed, and minutes
     * with nothing left are null (no minutes at all).
     *
     * @param  array<array-key, mixed>|null  $data
     * @return array<string, mixed>|null
     */
    public static function normalize(?array $data): ?array
    {
        $clean = function (mixed $value) use (&$clean): mixed {
            if (is_array($value)) {
                $isList = array_is_list($value);
                $value = array_filter(array_map($clean, $value), fn (mixed $item): bool => $item !== null);

                // Removing an empty row of a list leaves a hole in the keys: renumber the list.
                return $value === [] ? null : ($isList ? array_values($value) : $value);
            }

            if (is_string($value)) {
                return trim($value) === '' ? null : $value;
            }

            return $value;
        };

        $result = $clean($data ?? []);

        return is_array($result) ? $result : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     *
     * @throws ValidationException
     */
    public static function validate(array $data): void
    {
        $rules = self::rules();
        $unknown = array_diff(array_keys($data), array_map(fn (string $key): string => explode('.', $key)[0], array_keys($rules)));

        $validator = Validator::make($data, $rules, [], self::attributes());
        $validator->after(function ($validator) use ($unknown): void {
            foreach ($unknown as $key) {
                $validator->errors()->add((string) $key, __('validation.prohibited', ['attribute' => (string) $key]));
            }
        });

        if ($validator->fails()) {
            throw new ValidationException($validator, null, 'minutes');
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'context' => self::text(2000),
            'need' => self::text(2000),
            'goal' => self::text(2000),
            'constraints' => self::text(2000),
            'next_step' => self::text(2000),
            'participants' => ['nullable', 'array', 'max:20'],
            'participants.*' => ['array:name,role'],
            'participants.*.name' => ['required', 'string', 'max:150', 'regex:'.PlainText::LINE],
            'participants.*.role' => ['nullable', 'string', 'max:150', 'regex:'.PlainText::LINE],
            'decisions' => ['nullable', 'array', 'max:20'],
            'decisions.*' => ['array:text'],
            'decisions.*.text' => ['required', 'string', 'max:500', 'regex:'.PlainText::LINE],
            'actions' => ['nullable', 'array', 'max:20'],
            'actions.*' => ['array:what,owner,due_on'],
            'actions.*.what' => ['required', 'string', 'max:300', 'regex:'.PlainText::LINE],
            'actions.*.owner' => ['nullable', 'string', 'max:150', 'regex:'.PlainText::LINE],
            'actions.*.due_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function attributes(): array
    {
        $names = [];

        foreach (array_keys(self::rules()) as $key) {
            $names[$key] = __('interactions.minutes.fields.'.explode('.', $key)[0]);
        }

        return $names;
    }

    /**
     * @return list<mixed>
     */
    private static function text(int $max): array
    {
        return ['nullable', 'string', 'max:'.$max, 'regex:'.PlainText::TEXT];
    }
}
