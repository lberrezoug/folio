<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Permissions of an API token. None includes another.
 */
enum ApiAbility: string implements HasLabel
{
    case Companies = 'companies:read';
    case Contacts = 'contacts:read';
    case Engagements = 'engagements:read';
    case Tasks = 'tasks:read';
    case Quotes = 'quotes:read';
    case Invoices = 'invoices:read';
    case Drafts = 'drafts:write';
    case InvoiceDrafts = 'invoices:write';

    public function getLabel(): string
    {
        return match ($this) {
            self::Companies => __('api.abilities.companies'),
            self::Contacts => __('api.abilities.contacts'),
            self::Engagements => __('api.abilities.engagements'),
            self::Tasks => __('api.abilities.tasks'),
            self::Quotes => __('api.abilities.quotes'),
            self::Invoices => __('api.abilities.invoices'),
            self::Drafts => __('api.abilities.drafts'),
            self::InvoiceDrafts => __('api.abilities.invoice_drafts'),
        };
    }

    public function writes(): bool
    {
        return in_array($this, [self::Drafts, self::InvoiceDrafts], true);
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
            self::Companies, self::Tasks, self::Drafts, self::InvoiceDrafts => [],
            self::Contacts => ['contact'],
            self::Engagements => ['contract', 'mission'],
            self::Quotes => ['quote'],
            self::Invoices => ['invoice'],
        };
    }
}
