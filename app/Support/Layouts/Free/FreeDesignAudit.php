<?php

namespace App\Support\Layouts\Free;

use App\Enums\PdfFont;
use App\Pdf\FreeFieldValues;
use App\Support\Layouts\SampleDocument;
use App\Support\Locales;

/**
 * Runs the guard rails of a free design on the data of the four fictitious documents (quote,
 * proforma, invoice, credit note) in every language of the documents, so a text that fits a
 * French quote but not an English invoice is reported too.
 */
final class FreeDesignAudit
{
    public function __construct(private readonly SampleDocument $sample, private readonly FreeDesignChecker $checker) {}

    /**
     * @return list<FreeIssue>
     */
    public function issues(FreeDesign $design, ?PdfFont $bodyFont = null): array
    {
        $samples = [];
        $accent = '#1f2937';

        foreach (Locales::codes() as $locale) {
            foreach ($this->sample->data($locale) as $data) {
                $samples[] = Locales::run($locale, fn (): array => $this->linesOf($data));

                if (is_string($data['color'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}\z/', $data['color']) === 1) {
                    $accent = $data['color'];
                }
            }
        }

        return $this->checker->check($design, $samples, $accent, $bodyFont);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, list<string>>
     */
    private function linesOf(array $data): array
    {
        $lines = [];

        foreach (FreeField::cases() as $field) {
            $lines[$field->value] = array_map(fn (array $line): string => $line['text'], FreeFieldValues::lines($field, $data));
        }

        $lines['totals'] = [FreeFieldValues::totalLine($data)];

        return $lines;
    }
}
