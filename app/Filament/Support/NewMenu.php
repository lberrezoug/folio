<?php

namespace App\Filament\Support;

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Interactions\InteractionResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Opportunities\OpportunityResource;
use App\Filament\Resources\Quotes\QuoteResource;
use Filament\Resources\Resource;

/**
 * "Nouveau" button of the top bar: the creations the current user may do,
 * in the order of the client journey. Empty list = no button.
 */
final class NewMenu
{
    /** @var array<class-string<resource>, string> */
    private const ITEMS = [
        CompanyResource::class => 'new_prospect',
        OpportunityResource::class => 'new_opportunity',
        InteractionResource::class => 'new_interaction',
        QuoteResource::class => 'new_quote',
        InvoiceResource::class => 'new_invoice',
    ];

    /**
     * @return list<array{label: string, url: string}>
     */
    public static function items(): array
    {
        $items = [];

        foreach (self::ITEMS as $resource => $key) {
            if ($resource::hasPage('create') && $resource::canCreate()) {
                $items[] = ['label' => __('navigation.'.$key), 'url' => $resource::getUrl('create')];
            }
        }

        return $items;
    }
}
