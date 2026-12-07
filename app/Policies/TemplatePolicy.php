<?php

namespace App\Policies;

use App\Enums\Area;

class TemplatePolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Catalog;
    }
}
