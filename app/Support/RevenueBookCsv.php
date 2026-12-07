<?php

namespace App\Support;

use Brick\Math\BigDecimal;

/**
 * Revenue book CSV: UTF-8 with BOM (Excel), ";" separator, amounts
 * with decimal point. Any text starting (after any spaces) with = + - @ is neutralized by an
 * apostrophe (formula injection in a spreadsheet).
 */
final class RevenueBookCsv
{
    /**
     * @param  array{rows: list<array{date: string, invoice: string, client: string, method: string, reference: string, amount: BigDecimal}>, total: BigDecimal}  $book
     */
    public function render(array $book): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['Date', 'Facture', 'Client', 'Mode', 'Référence', 'Montant (DA)'], ';', '"', '');

        foreach ($book['rows'] as $row) {
            fputcsv($handle, [
                $row['date'],
                self::safe($row['invoice']),
                self::safe($row['client']),
                self::safe($row['method']),
                self::safe($row['reference']),
                (string) $row['amount']->toScale(2),
            ], ';', '"', '');
        }

        fputcsv($handle, ['TOTAL', '', '', '', '', (string) $book['total']->toScale(2)], ';', '"', '');
        rewind($handle);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        return "\xEF\xBB\xBF".$content;
    }

    private static function safe(string $value): string
    {
        return CsvCell::safe($value);
    }
}
