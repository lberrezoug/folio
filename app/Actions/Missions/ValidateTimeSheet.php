<?php

namespace App\Actions\Missions;

use App\Enums\TimeSheetStatus;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Models\Mission;
use App\Models\TimeSheet;
use App\Settings\MissionSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Validation by the customer (name, date, optional signed scan already stored on
 * the private disk): the time sheet and its time entries no longer change.
 */
final class ValidateTimeSheet
{
    public function handle(TimeSheet $sheet, string $validatedBy, CarbonImmutable $validatedOn, ?string $signedPath = null): TimeSheet
    {
        if ($validatedOn->isAfter(CarbonImmutable::today())) {
            throw MissionException::futureDate(__('actions.dates.validation'));
        }

        return DB::transaction(function () use ($sheet, $validatedBy, $validatedOn, $signedPath): TimeSheet {
            // Same lock order as BuildTimeSheet: the mission, then the time sheet.
            Mission::query()->lockForUpdate()->findOrFail($sheet->mission_id);
            $current = TimeSheet::query()->lockForUpdate()->findOrFail($sheet->id);

            if ($current->isValidated()) {
                throw LockedDocumentException::locked(__('actions.subjects.time_sheet_of', ['month' => $current->label()]));
            }

            // The time entries may have changed since preparation: the total used
            // as the quantity of the time-and-materials invoice is recalculated before freezing.
            $current = app(BuildTimeSheet::class)->handle($current->mission, $current->year, $current->month);

            $current->forceFill([
                'status' => TimeSheetStatus::Validated,
                'hours_per_day' => app(MissionSettings::class)->hours_per_day,
                'validated_by' => $validatedBy,
                'validated_on' => $validatedOn,
                'signed_file_path' => $signedPath,
            ])->save();

            $sheet->setRawAttributes($current->getAttributes(), sync: true);

            return $sheet;
        });
    }
}
