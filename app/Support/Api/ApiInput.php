<?php

namespace App\Support\Api;

use App\Support\PlainText;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;

/**
 * JSON body of a write request, read strictly: known fields only, bounded sizes, plain text. The
 * first problem found stops the request with a 422 naming the field.
 */
final class ApiInput
{
    public const REFERENCE_MAX = 100;

    private const DEPTH = 8;

    /**
     * @param  array<array-key, mixed>  $data
     * @param  string  $path  prefix of the field names in messages, such as "lines.0."
     */
    private function __construct(private readonly array $data, private readonly string $path = '') {}

    /**
     * @param  list<string>  $fields  every field the route knows
     */
    public static function read(Request $request, array $fields): self
    {
        if (! $request->isJson()) {
            ApiResponse::abort(415, 'unsupported_media_type', 'Send JSON, with the header Content-Type: application/json.');
        }

        $max = (int) config('folio.api.max_body_bytes');

        // The announced size first: no need to read a body that is refused anyway.
        if ((int) $request->header('Content-Length') > $max || strlen($request->getContent()) > $max) {
            ApiResponse::abort(413, 'payload_too_large', "The body must not exceed {$max} bytes.");
        }

        $data = json_decode($request->getContent(), true, self::DEPTH);

        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            ApiResponse::abort(422, 'invalid_parameter', 'The body must be a JSON object.');
        }

        return (new self($data))->only($fields);
    }

    /**
     * One line of text.
     */
    public function line(string $field, int $max = 255): string
    {
        return $this->text($field, $max, PlainText::LINE) ?? $this->invalid($field, 'given');
    }

    /**
     * Text on several lines, or null.
     */
    public function optionalText(string $field, int $max): ?string
    {
        return $this->text($field, $max, PlainText::TEXT);
    }

    public function optionalLine(string $field, int $max): ?string
    {
        return $this->text($field, $max, PlainText::LINE);
    }

    /**
     * Runs the reader of each field present in the body; null clears an optional field.
     *
     * @param  array<string, Closure(): mixed>  $readers
     * @return array<string, mixed>
     */
    public function present(array $readers): array
    {
        return array_map(fn (Closure $read): mixed => $read(), array_intersect_key($readers, $this->data));
    }

    /**
     * @param  list<string>  $fields
     */
    public function requireOneOf(array $fields): void
    {
        if (array_intersect($fields, array_keys($this->data)) === []) {
            ApiResponse::abort(422, 'invalid_parameter', 'Send at least one field to change: '.implode(', ', $fields).'.');
        }
    }

    public function optionalPattern(string $field, string $pattern, string $expected): ?string
    {
        $value = $this->data[$field] ?? null;

        if ($value !== null && (! is_string($value) || preg_match($pattern, $value) !== 1)) {
            $this->invalid($field, $expected);
        }

        return $value;
    }

    public function optionalEmail(string $field): ?string
    {
        $value = $this->text($field, 255, PlainText::LINE);

        if ($value !== null && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->invalid($field, 'an e-mail address');
        }

        return $value;
    }

    public function optionalDate(string $field): ?string
    {
        $value = $this->data[$field] ?? null;

        if ($value !== null && (! is_string($value) || preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $part) !== 1 || (int) $part[1] < 1900 || ! checkdate((int) $part[2], (int) $part[3], (int) $part[1]))) {
            $this->invalid($field, 'a date such as 2026-01-31');
        }

        return $value;
    }

    /**
     * Date and time with its offset, as the API returns them.
     */
    public function time(string $field): CarbonImmutable
    {
        $value = $this->data[$field] ?? null;
        $time = is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})\z/', $value) === 1
            ? rescue(fn (): CarbonImmutable => CarbonImmutable::parse($value), report: false)
            : null;

        return $time ?? $this->invalid($field, 'the date and time returned by the API for this record');
    }

    public function boolean(string $field): bool
    {
        $value = $this->data[$field] ?? null;

        return is_bool($value) ? $value : $this->invalid($field, 'true or false');
    }

    /**
     * @param  list<string>  $values
     */
    public function optionalChoice(string $field, array $values): ?string
    {
        return ($this->data[$field] ?? null) === null ? null : $this->choice($field, $values);
    }

    public function reference(string $field): string
    {
        $value = $this->data[$field] ?? null;

        if (! is_string($value) || preg_match('/\A[A-Za-z0-9._:\/-]{1,'.self::REFERENCE_MAX.'}\z/', $value) !== 1) {
            $this->invalid($field, '1 to '.self::REFERENCE_MAX.' characters among letters, digits and . _ : / -');
        }

        return $value;
    }

    public function string(string $field): string
    {
        $value = $this->data[$field] ?? null;

        return is_string($value) && $value !== '' ? $value : $this->invalid($field, 'a string');
    }

    /**
     * Decimal number sent as a string: a JSON number goes through a float in most programs.
     *
     * @param  int  $digits  digits allowed before the decimal point
     */
    public function decimal(string $field, int $digits): string
    {
        return $this->optionalDecimal($field, $digits) ?? $this->invalid($field, 'given');
    }

    public function optionalDecimal(string $field, int $digits): ?string
    {
        $value = $this->data[$field] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_string($value) || preg_match('/\A\d{1,'.$digits.'}(\.\d{1,2})?\z/', $value) !== 1) {
            $this->invalid($field, "a string such as \"1500.00\": at most {$digits} digits and 2 decimals, not negative");
        }

        return $value;
    }

    public function optionalInteger(string $field, int $min, int $max): ?int
    {
        $value = $this->data[$field] ?? null;

        if ($value !== null && (! is_int($value) || $value < $min || $value > $max)) {
            $this->invalid($field, "a whole number from {$min} to {$max}");
        }

        return $value;
    }

    /**
     * @param  list<string>  $values
     */
    public function choice(string $field, array $values): string
    {
        $value = $this->data[$field] ?? null;

        return is_string($value) && in_array($value, $values, true) ? $value : $this->invalid($field, 'one of '.implode(', ', $values));
    }

    /**
     * List of objects.
     *
     * @param  list<string>  $fields  every field an object may have
     * @return list<self>
     */
    public function items(string $field, int $max, array $fields): array
    {
        $items = [];

        foreach ($this->list($field, $max) as $index => $item) {
            if (! is_array($item) || ($item !== [] && array_is_list($item))) {
                $this->invalid("{$field}.{$index}", 'an object');
            }

            $items[] = (new self($item, "{$this->path}{$field}.{$index}."))->only($fields);
        }

        return $items;
    }

    /**
     * List of one-line texts.
     *
     * @return list<string>
     */
    public function lines(string $field, int $max, int $length = 255): array
    {
        $list = $this->list($field, $max);
        $item = new self($list, "{$this->path}{$field}.");

        return array_map(fn (int $index): string => $item->line((string) $index, $length), array_keys($list));
    }

    public function invalid(string $field, string $expected): never
    {
        ApiResponse::abort(422, 'invalid_parameter', "{$this->path}{$field} must be {$expected}.");
    }

    /**
     * @param  list<string>  $fields
     */
    private function only(array $fields): self
    {
        if (array_diff(array_map(strval(...), array_keys($this->data)), $fields) !== []) {
            // The unknown name is not repeated: it comes from outside.
            $where = $this->path === '' ? 'The body' : rtrim($this->path, '.');
            ApiResponse::abort(422, 'invalid_parameter', "{$where} has an unknown field. Known fields: ".implode(', ', $fields).'.');
        }

        return $this;
    }

    /**
     * @return list<mixed>
     */
    private function list(string $field, int $max): array
    {
        $list = $this->data[$field] ?? null;

        if (! is_array($list) || ! array_is_list($list) || $list === [] || count($list) > $max) {
            $this->invalid($field, "a list of 1 to {$max} items");
        }

        return $list;
    }

    private function text(string $field, int $max, string $pattern): ?string
    {
        $value = $this->data[$field] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_string($value) || trim($value) === '' || mb_strlen($value) > $max || preg_match($pattern, $value) !== 1) {
            $this->invalid($field, "plain text of 1 to {$max} characters");
        }

        // Texts end up in e-mails whose content goes through the template engine.
        if (preg_match('/\{[\{%#]/', $value) === 1) {
            $this->invalid($field, 'free of template marks ({{, {%, {#)');
        }

        return trim($value);
    }
}
