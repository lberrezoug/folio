<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ChecklistPhase: string implements HasLabel
{
    case Launch = 'launch';
    case Closing = 'closing';

    public function getLabel(): string
    {
        return match ($this) {
            self::Launch => __('enums.checklist_phase.launch'),
            self::Closing => __('enums.checklist_phase.closing'),
        };
    }
}
