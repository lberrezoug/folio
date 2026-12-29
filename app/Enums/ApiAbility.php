<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Permissions of an API token. None includes another.
 */
enum ApiAbility: string implements HasLabel
{
    case Companies = 'companies:read';
    case CompanyDetails = 'companies:details';
    case CompanyWrites = 'companies:write';
    case Contacts = 'contacts:read';
    case ContactDetails = 'contacts:details';
    case ContactWrites = 'contacts:write';
    case Engagements = 'engagements:read';
    case Tasks = 'tasks:read';
    case TaskWrites = 'tasks:write';
    case Contracts = 'contracts:read';
    case ContractDrafts = 'contracts:write';
    case Quotes = 'quotes:read';
    case Drafts = 'drafts:write';
    case Invoices = 'invoices:read';
    case InvoiceDrafts = 'invoices:write';
    case Payments = 'payments:read';

    public function getLabel(): string
    {
        return match ($this) {
            self::Companies => __('api.abilities.companies'),
            self::CompanyDetails => __('api.abilities.company_details'),
            self::CompanyWrites => __('api.abilities.company_writes'),
            self::Contacts => __('api.abilities.contacts'),
            self::ContactDetails => __('api.abilities.contact_details'),
            self::ContactWrites => __('api.abilities.contact_writes'),
            self::Engagements => __('api.abilities.engagements'),
            self::Tasks => __('api.abilities.tasks'),
            self::TaskWrites => __('api.abilities.task_writes'),
            self::Contracts => __('api.abilities.contracts'),
            self::ContractDrafts => __('api.abilities.contract_drafts'),
            self::Quotes => __('api.abilities.quotes'),
            self::Drafts => __('api.abilities.drafts'),
            self::Invoices => __('api.abilities.invoices'),
            self::InvoiceDrafts => __('api.abilities.invoice_drafts'),
            self::Payments => __('api.abilities.payments'),
        };
    }

    /**
     * Shown under the permission when a token is created.
     *
     * @return array<string, string>
     */
    public static function descriptions(): array
    {
        $descriptions = [];

        foreach (self::cases() as $ability) {
            $descriptions[$ability->value] = __('api.abilities_help.'.str_replace(':', '_', $ability->value));
        }

        return $descriptions;
    }

    public function writes(): bool
    {
        return str_ends_with($this->value, ':write');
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
            self::Contacts => ['contact'],
            self::Engagements => ['contract', 'mission'],
            self::Quotes => ['quote'],
            self::Invoices => ['invoice'],
            default => [],
        };
    }
}
