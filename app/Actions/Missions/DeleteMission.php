<?php

namespace App\Actions\Missions;

use App\Exceptions\MissionException;
use App\Models\Mission;
use App\Models\SalesDocument;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a mission with its tasks, its checklists and the time entered on it. Refused once
 * something came out of the mission: see Mission::deletionBlockers().
 */
final class DeleteMission
{
    private const ATTEMPTS = 3;

    /**
     * @param  Closure(Mission): void|null  $guard  last checks, under the lock
     * @return int minutes of work deleted with the mission
     */
    public function handle(Mission $mission, ?Closure $guard = null): int
    {
        return DB::transaction(function () use ($mission, $guard): int {
            // The quote first, as everywhere: its date changes with the deletion.
            SalesDocument::query()->lockForUpdate()->find($mission->sales_document_id);
            // Nothing can be attached to the mission any more once this row is locked.
            $current = Mission::query()->lockForUpdate()->findOrFail($mission->id);
            $blockers = $current->deletionBlockers();

            if ($blockers !== []) {
                throw MissionException::notDeletable($blockers);
            }

            if ($guard !== null) {
                $guard($current);
            }

            $minutes = (int) $current->timeEntries()->sum('minutes');
            $current->delete();

            return $minutes;
        }, self::ATTEMPTS);
    }
}
