<?php

namespace App\Policies;

use App\Enums\Area;

class ProcessingActivityPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Settings;
    }
}
