<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Origin of the business contact.
 */
enum CompanySource: string implements HasLabel
{
    case Referral = 'referral';
    case Network = 'network';
    case LinkedIn = 'linkedin';
    case Website = 'website';
    case Event = 'event';
    case Prospecting = 'prospecting';
    case Tender = 'tender';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Referral => __('enums.company_source.referral'),
            self::Network => __('enums.company_source.network'),
            self::LinkedIn => __('enums.company_source.linked_in'),
            self::Website => __('enums.company_source.website'),
            self::Event => __('enums.company_source.event'),
            self::Prospecting => __('enums.company_source.prospecting'),
            self::Tender => __('enums.company_source.tender'),
            self::Other => __('enums.company_source.other'),
        };
    }
}
