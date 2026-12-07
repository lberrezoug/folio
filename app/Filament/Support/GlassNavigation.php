<?php

namespace App\Filament\Support;

use App\Enums\InterfaceStyle;
use App\Settings\AppearanceSettings;

/**
 * Navigation of the glass style: sections are items with an icon that fold (open by
 * default), their entries are plain text under a thin rail. The classic style keeps labelled
 * sections and entries with icons.
 */
final class GlassNavigation
{
    public static function isGlass(): bool
    {
        return AppearanceSettings::currentStyle() === InterfaceStyle::Glass;
    }
}
