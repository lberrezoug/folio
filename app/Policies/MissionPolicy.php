<?php

namespace App\Policies;

use App\Enums\Area;

/**
 * Everything in a mission can be edited (specifications); roles with read access view.
 * A mission carrying an acceptance report, a time sheet, a report or an invoice cannot be
 * deleted: the restrictOnDelete foreign keys prevent it.
 */
class MissionPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Missions;
    }
}
