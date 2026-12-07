<?php

namespace App\Enums;

/**
 * Level of access of a role to an area of Folio. Each level includes the lower ones.
 */
enum Access: int
{
    case None = 0;
    case Read = 1;
    case Write = 2;

    public function includes(self $needed): bool
    {
        return $this->value >= $needed->value;
    }
}
