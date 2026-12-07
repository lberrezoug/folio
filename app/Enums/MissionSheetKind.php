<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Kind of a mission sheet (a structured form with a PDF built from the kit template).
 */
enum MissionSheetKind: string implements HasLabel
{
    case Kickoff = 'kickoff';
    case Delivery = 'delivery';
    case Closing = 'closing';

    public function getLabel(): string
    {
        return __('enums.mission_sheet_kind.'.$this->value);
    }

    /**
     * Key of the kit template the PDF is built from.
     */
    public function templateKey(): string
    {
        return match ($this) {
            self::Kickoff => 'fiche-lancement',
            self::Delivery => 'note-livraison',
            self::Closing => 'cloture-mission',
        };
    }

    /**
     * The client signs a printed copy: its scan can be filed once the sheet is issued.
     */
    public function acceptsSignedScan(): bool
    {
        return $this === self::Delivery;
    }

    /**
     * A mission has at most one sheet of this kind.
     */
    public function isUnique(): bool
    {
        return $this !== self::Delivery;
    }
}
