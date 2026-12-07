<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AcceptanceDecision: string implements HasColor, HasLabel
{
    case Accepted = 'accepted';
    case AcceptedWithReserves = 'with_reserves';
    case Refused = 'refused';

    public function getLabel(): string
    {
        return match ($this) {
            self::Accepted => __('enums.acceptance_decision.accepted'),
            self::AcceptedWithReserves => __('enums.acceptance_decision.accepted_with_reserves'),
            self::Refused => __('enums.acceptance_decision.refused'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Accepted => 'success',
            self::AcceptedWithReserves => 'warning',
            self::Refused => 'danger',
        };
    }
}
