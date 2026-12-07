<?php

namespace App\Pdf;

use App\Support\Layouts\Free\FreeField;

/**
 * What each bound field of a free layout prints, taken from the data the PDF classes already
 * prepare for the fixed styles (strings, never recomputed here). Call inside
 * Locales::forDocuments(): the texts are in the language of the document.
 */
final class FreeFieldValues
{
    /**
     * Lines of a field, in order; "muted" lines (translations) are printed in grey unless the
     * element has a color of its own. Empty when the document does not have this information.
     *
     * @param  array<string, mixed>  $data  data of the PDF class
     * @return list<array{text: string, muted: bool}>
     */
    public static function lines(FreeField $field, array $data): array
    {
        $lines = match ($field) {
            FreeField::IssuerName => self::strings($data['identityName'] ?? null),
            FreeField::IssuerActivity => self::strings($data['activity'] ?? null),
            FreeField::IssuerContact => self::strings($data['contactLines'] ?? null),
            FreeField::IssuerLegal => self::strings($data['legalLines'] ?? null),
            FreeField::DocumentTitle => self::strings($data['heading'] ?? null),
            FreeField::DocumentType => self::strings($data['headingType'] ?? null),
            FreeField::DocumentNumber => self::strings(self::entry($data['numberMeta'] ?? null, 'value')),
            FreeField::DocumentDate => self::strings(self::meta($data, 'date')),
            FreeField::DocumentDue => self::strings(self::meta($data, 'due') ?? self::meta($data, 'valid_until')),
            FreeField::DocumentReference => self::strings(self::meta($data, 'quote_ref')),
            FreeField::DocumentSubject => self::strings(filled($data['subject'] ?? null)
                ? __('client_documents.common.subject', ['subject' => (string) $data['subject']])
                : null),
            FreeField::ClientName => self::strings($data['clientName'] ?? null),
            FreeField::ClientAddress => self::split($data['clientAddress'] ?? null),
            FreeField::ClientIds => self::strings($data['clientIdLines'] ?? null),
            FreeField::ClientAttention => self::strings($data['attention'] ?? null),
            FreeField::LegalMentions => self::mentions($data['legal'] ?? null),
            FreeField::PaymentTerms => [...self::strings($data['paymentLine'] ?? null), ...self::strings($data['paymentTerms'] ?? null)],
            FreeField::PaymentBank => [...self::strings($data['bankLines'] ?? null), ...self::strings($data['transferReference'] ?? null)],
            FreeField::CreditScope => self::strings($data['scope'] ?? null),
            FreeField::CreditReason => self::strings(filled($data['reason'] ?? null)
                ? __('client_documents.credit_note.reason', ['reason' => (string) $data['reason']])
                : null),
        };

        return array_map(fn (array|string $line): array => is_array($line) ? $line : ['text' => $line, 'muted' => false], $lines);
    }

    /**
     * The line of the totals element.
     *
     * @param  array<string, mixed>  $data
     */
    public static function totalLine(array $data): string
    {
        return is_string($data['totalLine'] ?? null) ? $data['totalLine'] : '';
    }

    /**
     * Columns and rows of the lines table: the full table of quotes, proformas and invoices,
     * or the two columns of a credit note.
     *
     * @param  array<string, mixed>  $data
     * @return array{columns: list<array{key: string, label: string, align: string, width: float|null}>, rows: list<array<string, string>>}
     */
    public static function table(array $data, bool $lineNumbers): array
    {
        $column = fn (string $key, string $label, string $align = 'left', ?float $width = null): array => ['key' => $key, 'label' => $label, 'align' => $align, 'width' => $width];

        if (! is_array($data['rows'] ?? null)) {
            return [
                'columns' => [
                    $column('description', (string) __('client_documents.common.col_description')),
                    $column('total', (string) __('client_documents.common.col_total'), 'right', 22.0),
                ],
                'rows' => [[
                    'description' => (string) ($data['description'] ?? ''),
                    'total' => (string) ($data['lineTotal'] ?? ''),
                ]],
            ];
        }

        $columns = [
            ...($lineNumbers ? [$column('number', 'N°', 'left', 5.0)] : []),
            $column('description', (string) __('client_documents.common.col_description')),
            $column('quantity', (string) __('client_documents.common.col_quantity'), 'right', 10.0),
            $column('unit', (string) __('client_documents.common.col_unit'), 'left', 10.0),
            $column('unitPrice', (string) __('client_documents.common.col_unit_price'), 'right', 15.0),
            $column('total', (string) __('client_documents.common.col_total'), 'right', 16.0),
        ];

        $rows = [];

        foreach ($data['rows'] as $row) {
            if (is_array($row)) {
                $rows[] = array_map(fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $row);
            }
        }

        return ['columns' => $columns, 'rows' => $rows];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function meta(array $data, string $key): ?string
    {
        foreach (is_array($data['meta'] ?? null) ? $data['meta'] : [] as $entry) {
            if (is_array($entry) && ($entry['key'] ?? null) === $key) {
                return self::entry($entry, 'line');
            }
        }

        return null;
    }

    private static function entry(mixed $entry, string $key): ?string
    {
        return is_array($entry) && is_string($entry[$key] ?? null) ? $entry[$key] : null;
    }

    /**
     * @return list<string>
     */
    private static function split(mixed $text): array
    {
        return is_string($text) ? array_values(array_filter(array_map('trim', preg_split('/\R/', $text) ?: []), fn (string $line): bool => $line !== '')) : [];
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        if (is_string($value)) {
            return filled($value) ? [$value] : [];
        }

        return is_array($value) ? array_values(array_filter($value, fn (mixed $item): bool => is_string($item) && $item !== '')) : [];
    }

    /**
     * @return list<array{text: string, muted: bool}>
     */
    private static function mentions(mixed $legal): array
    {
        $lines = [];

        foreach (is_array($legal) ? $legal : [] as $mention) {
            if (! is_array($mention)) {
                continue;
            }

            $lines[] = ['text' => (string) ($mention['text'] ?? ''), 'muted' => false];

            if (filled($mention['translation'] ?? null)) {
                $lines[] = ['text' => (string) $mention['translation'], 'muted' => true];
            }
        }

        return $lines;
    }
}
