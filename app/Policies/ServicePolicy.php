<?php

namespace App\Policies;

use App\Enums\Area;

class ServicePolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Catalog;
    }
}
