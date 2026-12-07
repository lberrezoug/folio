<?php

namespace App\Policies;

use App\Enums\Area;
use App\Models\User;

/**
 * Owner only (personal data of prospects; the accountant sees accounting
 * records only). Requests are created by the mailbox reader, never by hand.
 */
class InboundRequestPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Crm;
    }

    public function create(User $user): bool
    {
        return false;
    }
}
