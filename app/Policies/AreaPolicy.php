<?php

namespace App\Policies;

use App\Enums\Area;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Common rule: a user views what their role may view in the area of the model and writes where the role may
 * write (see Role::access and the invoicing box). Permanent deletion is refused to everyone (soft delete only).
 */
abstract class AreaPolicy
{
    /**
     * The area of Folio the model belongs to.
     */
    abstract protected function area(): Area;

    public function viewAny(User $user): bool
    {
        return $user->canView($this->area());
    }

    public function view(User $user, Model $model): bool
    {
        return $user->canView($this->area());
    }

    public function create(User $user): bool
    {
        return $user->canWrite($this->area());
    }

    public function update(User $user, Model $model): bool
    {
        return $user->canWrite($this->area());
    }

    public function delete(User $user, Model $model): bool
    {
        return $user->canWrite($this->area());
    }

    public function deleteAny(User $user): bool
    {
        return $user->canWrite($this->area());
    }

    public function restore(User $user, Model $model): bool
    {
        return $user->canWrite($this->area());
    }

    public function restoreAny(User $user): bool
    {
        return $user->canWrite($this->area());
    }

    public function reorder(User $user): bool
    {
        return $user->canWrite($this->area());
    }

    public function forceDelete(User $user, Model $model): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
