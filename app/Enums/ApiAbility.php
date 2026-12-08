<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Permissions of an API token. All of them are read permissions.
 */
enum ApiAbility: string implements HasLabel
{
    case Companies = 'companies:read';
    case Contacts = 'contacts:read';
    case Engagements = 'engagements:read';

    public function getLabel(): string
    {
        return match ($this) {
            self::Companies => __('api.abilities.companies'),
            self::Contacts => __('api.abilities.contacts'),
            self::Engagements => __('api.abilities.engagements'),
        };
    }

    /**
     * Record types of the deletions list covered by this permission. Removed companies are listed
     * for every token: a company takes its records with it.
     *
     * @return list<string>
     */
    public function removalTypes(): array
    {
        return match ($this) {
            self::Companies => [],
            self::Contacts => ['contact'],
            self::Engagements => ['contract', 'mission'],
        };
    }
}
