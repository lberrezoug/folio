<?php

namespace App\Actions\Missions;

use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Models\MissionSheet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Issue of a mission sheet: from then on it is frozen (only the signed scan can be filed).
 */
final class IssueMissionSheet
{
    /** Keys the forms fill in by default. */
    private const DEFAULTED = ['delivered_on', 'closed_on', 'acceptance_days'];

    public function handle(MissionSheet $sheet): MissionSheet
    {
        return DB::transaction(function () use ($sheet): MissionSheet {
            $current = MissionSheet::query()->lockForUpdate()->findOrFail($sheet->id);

            if ($current->isIssued()) {
                throw LockedDocumentException::locked(__('actions.subjects.issued_sheet'), feminine: true);
            }

            // Dates and delays filled in by default do not count as content.
            $content = array_diff_key($current->data, array_flip(self::DEFAULTED));

            if (array_filter($content, fn (mixed $value): bool => ! blank($value) && $value !== false && $value !== []) === []) {
                throw MissionException::emptySheet();
            }

            $current->forceFill(['issued_on' => CarbonImmutable::today()])->save();

            $sheet->setRawAttributes($current->getAttributes(), sync: true);

            return $sheet;
        });
    }
}
