<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserInvitation;

/**
 * Invitations: visible and revocable by active owners only.
 * They are created only by UserAdministration::invite().
 */
class UserInvitationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() && $user->isActive();
    }

    public function view(User $user, UserInvitation $invitation): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, UserInvitation $invitation): bool
    {
        return $this->viewAny($user) && $invitation->isPending();
    }

    public function delete(User $user, UserInvitation $invitation): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
