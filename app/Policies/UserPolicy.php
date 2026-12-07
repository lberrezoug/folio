<?php

namespace App\Policies;

use App\Models\User;

/**
 * Account management: active owners only. Nobody acts on their
 * own account (role, deactivation, deletion); the last owner is
 * additionally protected by UserAdministration, under lock.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isActiveOwner($user);
    }

    public function view(User $user, User $target): bool
    {
        return $this->isActiveOwner($user);
    }

    /**
     * Invite a person (there is no direct account creation).
     */
    public function create(User $user): bool
    {
        return $this->isActiveOwner($user);
    }

    public function update(User $user, User $target): bool
    {
        return $this->isActiveOwner($user) && $user->isNot($target);
    }

    public function delete(User $user, User $target): bool
    {
        return $this->isActiveOwner($user) && $user->isNot($target);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, User $target): bool
    {
        return false;
    }

    public function forceDelete(User $user, User $target): bool
    {
        return false;
    }

    private function isActiveOwner(User $user): bool
    {
        return $user->isOwner() && $user->isActive();
    }
}
