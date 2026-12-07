<?php

namespace App\Policies;

use App\Enums\Area;

class OpportunityPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Crm;
    }
}
