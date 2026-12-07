<?php

namespace App\Pdf;

use App\Models\TimeEntry;
use App\Models\TimeSheet;
use App\Pdf\Concerns\BuildsLetterhead;
use App\Settings\IdentitySettings;
use App\Settings\MissionSettings;
use App\Support\Duration;
use App\Support\Locales;
use App\Support\Money;

/**
 * Monthly time sheet: fixed table (Blade view, escaped data), like
 * invoices; the Twig context carries only strings, no rows.
 */
final class TimeSheetPdf
{
    use BuildsLetterhead;

    public function __construct(
        private readonly IdentitySettings $identity,
        private readonly MissionSettings $missions,
    ) {}

    public function render(TimeSheet $sheet): string
    {
        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($sheet): string {
            return app(DompdfRenderer::class)->render($this->html($sheet));
        }, $sheet->mission->documentLocale());
    }

    public function html(TimeSheet $sheet): string
    {
        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($sheet): string {
            $hours = $this->missions->hours_per_day;
            $mission = $sheet->mission;

            return view('pdf.time-sheet', $this->letterhead() + [
                'isDraft' => ! $sheet->isValidated(),
                'month' => $sheet->label(),
                'client' => $mission->company->legal_name,
                'reference' => collect([$mission->quote?->number, $mission->contract?->number])->filter()->implode(' / '),
                'rows' => $sheet->entries->map(fn (TimeEntry $entry): array => [
                    'date' => $entry->worked_on->format('d/m'),
                    'activity' => $entry->description,
                    'days' => Money::number(Duration::days($entry->minutes, $hours)),
                ])->all(),
                'totalDays' => Money::number($sheet->days($hours)),
                'validatedBy' => $sheet->validated_by,
                'validatedOn' => $sheet->validated_on?->format('d/m/Y'),
            ])->render();
        }, $sheet->mission->documentLocale());
    }

    public function filename(TimeSheet $sheet): string
    {
        return sprintf('releve-%d-%04d-%02d.pdf', $sheet->mission_id, $sheet->year, $sheet->month);
    }
}
