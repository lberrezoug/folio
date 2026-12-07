<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TimeSheetStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Validated = 'validated';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => __('enums.time_sheet_status.draft'),
            self::Validated => __('enums.time_sheet_status.validated'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Validated => 'success',
        };
    }
}
