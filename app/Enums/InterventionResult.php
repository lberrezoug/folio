<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum InterventionResult: string implements HasLabel
{
    case Resolved = 'resolved';
    case Partial = 'partial';
    case FollowUp = 'follow_up';

    public function getLabel(): string
    {
        return match ($this) {
            self::Resolved => __('enums.intervention_result.resolved'),
            self::Partial => __('enums.intervention_result.partial'),
            self::FollowUp => __('enums.intervention_result.follow_up'),
        };
    }
}
