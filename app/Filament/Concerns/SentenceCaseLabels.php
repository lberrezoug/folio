<?php

namespace App\Filament\Concerns;

use Illuminate\Support\Str;

/**
 * Titles in sentence case ("Journal d'activite") rather than Filament's English
 * title case ("Journal D'activite").
 */
trait SentenceCaseLabels
{
    public static function getTitleCaseModelLabel(): string
    {
        return Str::ucfirst(static::getModelLabel());
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return Str::ucfirst(static::getPluralModelLabel());
    }
}
