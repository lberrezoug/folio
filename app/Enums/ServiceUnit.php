<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ServiceUnit: string implements HasLabel
{
    case Flat = 'flat';
    case Day = 'day';
    case Month = 'month';
    case Hour = 'hour';
    case Session = 'session';
    case Unit = 'unit';

    public function getLabel(): string
    {
        return match ($this) {
            self::Flat => __('enums.service_unit.flat'),
            self::Day => __('enums.service_unit.day'),
            self::Month => __('enums.service_unit.month'),
            self::Hour => __('enums.service_unit.hour'),
            self::Session => __('enums.service_unit.session'),
            self::Unit => __('enums.service_unit.unit'),
        };
    }
}
