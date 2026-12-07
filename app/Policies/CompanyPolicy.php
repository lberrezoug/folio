<?php

namespace App\Policies;

use App\Enums\Area;

class CompanyPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Crm;
    }
}
