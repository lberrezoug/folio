<?php

namespace App\Policies;

use App\Enums\Area;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Seen, sent and dismissed by those who may write on accounting. No manual creation or
 * deletion: drafts come from the nightly command.
 */
class DunningDraftPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Accounting;
    }

    /**
     * Dunning concerns invoices: seen and handled by those who may write on accounting.
     */
    public function viewAny(User $user): bool
    {
        return $user->canWrite($this->area());
    }

    public function view(User $user, Model $model): bool
    {
        return $user->canWrite($this->area());
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, Model $model): bool
    {
        return false;
    }
}
