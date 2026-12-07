<?php

namespace App\Actions\Missions;

use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Models\Mission;
use App\Models\TimeEntry;
use App\Models\TimeSheet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Creates (or completes) the draft time sheet of a month: it attaches the month's time entries
 * that do not yet belong to any time sheet and recalculates the total.
 */
final class BuildTimeSheet
{
    public function handle(Mission $mission, int $year, int $month): TimeSheet
    {
        $from = CarbonImmutable::create($year, $month, 1)->startOfMonth();
        $to = $from->endOfMonth();

        return DB::transaction(function () use ($mission, $year, $month, $from, $to): TimeSheet {
            Mission::query()->lockForUpdate()->findOrFail($mission->id);

            $sheet = TimeSheet::query()->firstOrNew(['mission_id' => $mission->id, 'year' => $year, 'month' => $month]);

            if ($sheet->isValidated()) {
                throw LockedDocumentException::locked(__('actions.subjects.time_sheet_of', ['month' => $sheet->label()]));
            }

            $entries = fn (): Builder => TimeEntry::query()
                ->where('mission_id', $mission->id)
                ->whereBetween('worked_on', [$from->toDateString(), $to->toDateString()])
                ->where(fn (Builder $q) => $q->whereNull('time_sheet_id')->orWhere('time_sheet_id', $sheet->id));

            if (! $entries()->exists()) {
                throw MissionException::emptyTimeSheet(TimeSheet::monthLabel($year, $month));
            }

            $sheet->total_minutes = (int) $entries()->sum('minutes');
            $sheet->save();

            $entries()->whereNull('time_sheet_id')->update(['time_sheet_id' => $sheet->id]);

            return $sheet->load('entries');
        });
    }
}
