<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;

/**
 * Guard for panel routes that are not Filament pages: no response without a
 * user whose two-factor authentication is configured (on top of the panel middleware).
 */
trait RequiresConfiguredMfa
{
    protected function requireConfiguredMfa(): User
    {
        $user = request()->user();

        abort_unless($user instanceof User && $user->hasMfa(), 403);

        return $user;
    }
}
