<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum MissionStatus: string implements HasColor, HasLabel
{
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Delivered = 'delivered';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Planned => __('enums.mission_status.planned'),
            self::InProgress => __('enums.mission_status.in_progress'),
            self::Delivered => __('enums.mission_status.delivered'),
            self::Closed => __('enums.mission_status.closed'),
            self::Cancelled => __('enums.mission_status.cancelled'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Planned => 'gray',
            self::InProgress => 'info',
            self::Delivered => 'warning',
            self::Closed => 'success',
            self::Cancelled => 'danger',
        };
    }
}
