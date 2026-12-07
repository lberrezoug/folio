<?php

namespace App\Enums;

/**
 * Look of the panel, chosen by the owner in Settings > Appearance.
 * Glass (default): translucent panels over a gradient lit by the accent colour, light or
 * dark as each user prefers. Classic: the original opaque look, light or dark.
 */
enum InterfaceStyle: string
{
    case Glass = 'glass';
    case Classic = 'classic';

    public const DEFAULT = self::Glass;

    public function getLabel(): string
    {
        return __('appearance.styles.'.$this->value.'.label');
    }

    public function getDescription(): string
    {
        return __('appearance.styles.'.$this->value.'.description');
    }
}
