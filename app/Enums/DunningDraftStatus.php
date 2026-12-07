<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DunningDraftStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Dismissed = 'dismissed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => __('enums.dunning_draft_status.draft'),
            self::Sent => __('enums.dunning_draft_status.sent'),
            self::Dismissed => __('enums.dunning_draft_status.dismissed'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'warning',
            self::Sent => 'success',
            self::Dismissed => 'gray',
        };
    }
}
