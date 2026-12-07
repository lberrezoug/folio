<?php

namespace App\Policies;

use App\Enums\Area;

class DocumentLayoutPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Catalog;
    }
}
