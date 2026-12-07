<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ContractType: string implements HasLabel
{
    case Contract = 'contract';
    case Addendum = 'addendum';
    case Nda = 'nda';

    public function getLabel(): string
    {
        return match ($this) {
            self::Contract => __('enums.contract_type.contract'),
            self::Addendum => __('enums.contract_type.addendum'),
            self::Nda => __('enums.contract_type.nda'),
        };
    }

    /**
     * "Le contrat", "L'avenant", "Le NDA", for messages.
     */
    public function withArticle(): string
    {
        return match ($this) {
            self::Contract => __('enums.contract_type.contract_with_article'),
            self::Addendum => __('enums.contract_type.addendum_with_article'),
            self::Nda => __('enums.contract_type.nda_with_article'),
        };
    }
}
