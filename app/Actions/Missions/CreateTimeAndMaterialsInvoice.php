<?php

namespace App\Actions\Missions;

use App\Enums\InvoiceType;
use App\Enums\ServiceUnit;
use App\Exceptions\MissionException;
use App\Models\Invoice;
use App\Models\TimeSheet;
use App\Settings\DocumentSettings;
use App\Settings\MissionSettings;
use Illuminate\Support\Facades\DB;

/**
 * Draft time-and-materials invoice for a validated time sheet: one line "jours x taux
 * journalier". Only one per time sheet; the number comes at issue time.
 */
final class CreateTimeAndMaterialsInvoice
{
    public function __construct(
        private readonly DocumentSettings $documents,
        private readonly MissionSettings $missions,
    ) {}

    public function handle(TimeSheet $sheet): Invoice
    {
        if (! $sheet->isValidated()) {
            throw MissionException::timeSheetNotValidated();
        }

        $mission = $sheet->mission;

        if ($mission->daily_rate === null) {
            throw MissionException::noDailyRate();
        }

        $days = $sheet->days($this->missions->hours_per_day);

        if ($days->isZero()) {
            throw MissionException::zeroQuantity($sheet->label());
        }

        return DB::transaction(function () use ($sheet, $mission, $days): Invoice {
            TimeSheet::query()->lockForUpdate()->findOrFail($sheet->id);

            if (Invoice::query()->where('time_sheet_id', $sheet->id)->exists()) {
                throw MissionException::timeSheetInvoiced($sheet->label());
            }

            $invoice = Invoice::query()->create([
                'type' => InvoiceType::TimeAndMaterials,
                'company_id' => $mission->company_id,
                'contact_id' => $mission->contact_id,
                'quote_id' => $mission->sales_document_id,
                'mission_id' => $mission->id,
                'time_sheet_id' => $sheet->id,
                'subject' => $mission->title,
                'payment_term_days' => $this->documents->payment_term_days,
            ]);

            $invoice->lines()->create([
                'position' => 1,
                'description' => "Prestation en régie — {$sheet->label()}",
                'quantity' => (string) $days,
                'unit' => ServiceUnit::Day,
                'unit_price' => (string) $mission->daily_rate,
            ]);

            return $invoice->refresh()->load('lines');
        });
    }
}
