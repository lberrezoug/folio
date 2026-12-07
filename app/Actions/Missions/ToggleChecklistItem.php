<?php

namespace App\Actions\Missions;

use App\Models\MissionChecklistItem;
use Carbon\CarbonImmutable;

/**
 * Checks an item (date and time kept) or unchecks it.
 */
final class ToggleChecklistItem
{
    public function handle(MissionChecklistItem $item): MissionChecklistItem
    {
        $item->forceFill(['checked_at' => $item->checked_at === null ? CarbonImmutable::now() : null])->save();

        return $item;
    }
}
