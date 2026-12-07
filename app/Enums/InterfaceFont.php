<?php

namespace App\Enums;

/**
 * Fonts bundled with the panel theme (SIL Open Font License, served by Folio itself).
 * The owner picks one in Settings > Appearance; it applies to text and headings.
 */
enum InterfaceFont: string
{
    case Geist = 'geist';
    case Manrope = 'manrope';
    case Onest = 'onest';
    case IbmPlexSans = 'ibm-plex-sans';

    public const DEFAULT = self::Geist;

    /** CSS font-family name, as declared by the bundled @font-face rules. */
    public function family(): string
    {
        return match ($this) {
            self::Geist => 'Geist Sans',
            self::Manrope => 'Manrope',
            self::Onest => 'Onest',
            self::IbmPlexSans => 'IBM Plex Sans',
        };
    }

    public function getLabel(): string
    {
        return __('appearance.fonts.'.$this->value.'.label');
    }

    public function getDescription(): string
    {
        return __('appearance.fonts.'.$this->value.'.description');
    }
}
