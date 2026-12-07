<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum InvoiceType: string implements HasLabel
{
    case Deposit = 'deposit';
    case Balance = 'balance';
    case TimeAndMaterials = 'time_materials';
    case Standard = 'standard';

    public function getLabel(): string
    {
        return match ($this) {
            self::Deposit => __('enums.invoice_type.deposit'),
            self::Balance => __('enums.invoice_type.balance'),
            self::TimeAndMaterials => __('enums.invoice_type.time_and_materials'),
            self::Standard => __('enums.invoice_type.standard'),
        };
    }
}
