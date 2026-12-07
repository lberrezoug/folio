<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DunningChannel: string implements HasLabel
{
    case Email = 'email';
    case Letter = 'letter';

    public function getLabel(): string
    {
        return match ($this) {
            self::Email => __('enums.dunning_channel.email'),
            self::Letter => __('enums.dunning_channel.letter'),
        };
    }
}
