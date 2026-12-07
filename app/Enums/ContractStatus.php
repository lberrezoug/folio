<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ContractStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Signed = 'signed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => __('enums.contract_status.draft'),
            self::Issued => __('enums.contract_status.issued'),
            self::Signed => __('enums.contract_status.signed'),
            self::Cancelled => __('enums.contract_status.cancelled'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Issued => 'info',
            self::Signed => 'success',
            self::Cancelled => 'danger',
        };
    }
}
