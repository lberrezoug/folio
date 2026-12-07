<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CeilingLevel: string implements HasColor, HasLabel
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Danger = 'danger';
    case Exceeded = 'exceeded';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ok => __('enums.ceiling_level.ok'),
            self::Warning => __('enums.ceiling_level.warning'),
            self::Danger => __('enums.ceiling_level.danger'),
            self::Exceeded => __('enums.ceiling_level.exceeded'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ok => 'success',
            self::Warning => 'warning',
            self::Danger, self::Exceeded => 'danger',
        };
    }
}
