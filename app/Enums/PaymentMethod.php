<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentMethod: string implements HasLabel
{
    case Transfer = 'transfer';
    case Cheque = 'cheque';
    case Cash = 'cash';

    public function getLabel(): string
    {
        return match ($this) {
            self::Transfer => __('enums.payment_method.transfer'),
            self::Cheque => __('enums.payment_method.cheque'),
            self::Cash => __('enums.payment_method.cash'),
        };
    }
}
