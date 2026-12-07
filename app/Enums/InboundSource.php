<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum InboundSource: string implements HasLabel
{
    case Form = 'form';
    case Email = 'email';

    public function getLabel(): string
    {
        return match ($this) {
            self::Form => __('enums.inbound_source.form'),
            self::Email => __('enums.inbound_source.email'),
        };
    }
}
