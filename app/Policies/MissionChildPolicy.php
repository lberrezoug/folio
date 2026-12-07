<?php

namespace App\Policies;

use App\Enums\Area;

/**
 * Tasks, time entries, reports, time sheets, acceptance reports and checklists of a mission: the
 * roles that write on missions write, the others with access view. Locks (validated time sheet, signed
 * acceptance report) are carried by the models and actions.
 */
class MissionChildPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Missions;
    }
}
