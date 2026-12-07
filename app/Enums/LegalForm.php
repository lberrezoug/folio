<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum LegalForm: string implements HasLabel
{
    case Sarl = 'sarl';
    case Eurl = 'eurl';
    case Spa = 'spa';
    case Snc = 'snc';
    case Scs = 'scs';
    case IndividualCompany = 'ei';
    case AutoEntrepreneur = 'ae';
    case PublicEstablishment = 'public';
    case Association = 'association';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Sarl => __('enums.legal_form.sarl'),
            self::Eurl => __('enums.legal_form.eurl'),
            self::Spa => __('enums.legal_form.spa'),
            self::Snc => __('enums.legal_form.snc'),
            self::Scs => __('enums.legal_form.scs'),
            self::IndividualCompany => __('enums.legal_form.individual_company'),
            self::AutoEntrepreneur => __('enums.legal_form.auto_entrepreneur'),
            self::PublicEstablishment => __('enums.legal_form.public_establishment'),
            self::Association => __('enums.legal_form.association'),
            self::Other => __('enums.legal_form.other'),
        };
    }
}
