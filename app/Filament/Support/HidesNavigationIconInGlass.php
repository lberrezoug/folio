<?php

namespace App\Filament\Support;

use BackedEnum;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Glass style: the section carries the icon, its entries are plain text (Filament allows an
 * icon on a navigation group only when its items have none).
 */
trait HidesNavigationIconInGlass
{
    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return GlassNavigation::isGlass() ? null : static::$navigationIcon;
    }
}
