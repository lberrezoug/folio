<?php

namespace App\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum InteractionType: string implements HasIcon, HasLabel
{
    case Call = 'call';
    case Email = 'email';
    case Meeting = 'meeting';
    case Visit = 'visit';
    case Message = 'message';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Call => __('enums.interaction_type.call'),
            self::Email => __('enums.interaction_type.email'),
            self::Meeting => __('enums.interaction_type.meeting'),
            self::Visit => __('enums.interaction_type.visit'),
            self::Message => __('enums.interaction_type.message'),
            self::Other => __('enums.interaction_type.other'),
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Call => Heroicon::OutlinedPhone,
            self::Email => Heroicon::OutlinedEnvelope,
            self::Meeting => Heroicon::OutlinedUserGroup,
            self::Visit => Heroicon::OutlinedMapPin,
            self::Message => Heroicon::OutlinedChatBubbleLeftRight,
            self::Other => Heroicon::OutlinedEllipsisHorizontal,
        };
    }
}
