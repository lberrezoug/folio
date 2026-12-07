<?php

namespace App\Policies;

use App\Enums\Area;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

/**
 * Audit log: readable by the roles with access to the activity area (it cites contacts and
 * exchanges, closed to the accountant and to sales), never editable.
 */
class ActivityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canView(Area::Activity);
    }

    public function view(User $user, Activity $activity): bool
    {
        return $user->canView(Area::Activity);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Activity $activity): bool
    {
        return false;
    }

    public function delete(User $user, Activity $activity): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
