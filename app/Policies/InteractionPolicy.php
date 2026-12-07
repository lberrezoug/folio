<?php

namespace App\Policies;

use App\Enums\Area;

class InteractionPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Crm;
    }
}
