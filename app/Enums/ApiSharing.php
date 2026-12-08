<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Whether the read-only API returns a company. Automatic: once it is a client.
 */
enum ApiSharing: string implements HasLabel
{
    case Auto = 'auto';
    case Always = 'always';
    case Never = 'never';

    public function getLabel(): string
    {
        return match ($this) {
            self::Auto => __('api.sharing.auto'),
            self::Always => __('api.sharing.always'),
            self::Never => __('api.sharing.never'),
        };
    }
}
