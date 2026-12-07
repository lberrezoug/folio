<?php

namespace App\Actions\Users;

use App\Models\UserInvitation;

/**
 * Result of an invitation: the full link only exists here (shown once
 * to the inviter and sent by e-mail). It is never re-read from the database.
 */
final readonly class IssuedInvitation
{
    public function __construct(
        public UserInvitation $invitation,
        public string $url,
    ) {}
}
