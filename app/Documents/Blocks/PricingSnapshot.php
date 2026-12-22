<?php

namespace App\Documents\Blocks;

use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Support\AmountInWords;
use App\Support\Money;

/**
 * Pricing of a quote, formatted as strings. Read from the quote while the document is a
 * draft, frozen in the version at finalization.
 */
final readonly class PricingSnapshot
{
    /**
     * @param  list<array{description: string, quantity: string, unit: string, unit_price: string, total: string}>  $lines
     */
    public function __construct(
        public string $number,
        public array $lines,
        public string $total,
        public string $totalInWords,
        public string $totalRaw,
        public string $paymentTerms,
    ) {}

    public static function fromQuote(SalesDocument $quote): self
    {
        $lines = [];

        foreach ($quote->lines()->orderBy('position')->get() as $line) {
            /** @var SalesDocumentLine $line */
            $lines[] = [
                'description' => (string) $line->description,
                'quantity' => $line->displayQuantity(),
                'unit' => $line->unit->getLabel(),
                'unit_price' => $line->unit_price === null ? __('client_documents.common.to_complete') : Money::number($line->unit_price),
                'total' => $line->unit_price === null ? '' : Money::number($line->total),
            ];
        }

        return new self(
            number: (string) $quote->number,
            lines: $lines,
            total: Money::format($quote->total),
            totalInWords: AmountInWords::dinars($quote->total),
            totalRaw: (string) $quote->total,
            paymentTerms: (string) $quote->payment_terms,
        );
    }

    /**
     * @return array{number: string, lines: list<array{description: string, quantity: string, unit: string, unit_price: string, total: string}>, total: string, total_in_words: string, total_raw: string, payment_terms: string}
     */
    public function toArray(): array
    {
        return [
            'number' => $this->number,
            'lines' => $this->lines,
            'total' => $this->total,
            'total_in_words' => $this->totalInWords,
            'total_raw' => $this->totalRaw,
            'payment_terms' => $this->paymentTerms,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $lines = [];

        foreach (is_array($data['lines'] ?? null) ? $data['lines'] : [] as $line) {
            if (! is_array($line)) {
                continue;
            }

            $lines[] = [
                'description' => self::string($line['description'] ?? ''),
                'quantity' => self::string($line['quantity'] ?? ''),
                'unit' => self::string($line['unit'] ?? ''),
                'unit_price' => self::string($line['unit_price'] ?? ''),
                'total' => self::string($line['total'] ?? ''),
            ];
        }

        return new self(
            number: self::string($data['number'] ?? ''),
            lines: $lines,
            total: self::string($data['total'] ?? ''),
            totalInWords: self::string($data['total_in_words'] ?? ''),
            totalRaw: self::string($data['total_raw'] ?? ''),
            paymentTerms: self::string($data['payment_terms'] ?? ''),
        );
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
