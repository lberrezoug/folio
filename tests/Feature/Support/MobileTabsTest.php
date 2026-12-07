<?php

use App\Filament\Resources\InboundRequests\InboundRequestResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Support\MobileTabs;
use App\Models\InboundRequest;
use App\Models\User;
use Filament\Facades\Filament;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('gives the owner the Accueil, Demandes, Factures and Nouveau tabs', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    InboundRequest::factory()->count(2)->create();

    $this->get('/app')
        ->assertOk()
        ->assertSee('fo-tabbar', false)
        ->assertSee('aria-current="page"', false)
        ->assertSee(InboundRequestResource::getUrl('index'), false)
        ->assertSee(InvoiceResource::getUrl('index'), false);

    $tabs = MobileTabs::tabs();

    expect(array_column($tabs, 'label'))->toBe(['Accueil', 'Demandes', 'Factures'])
        ->and($tabs[1]['badge'])->toBe('2');
});

it('gives the accountant neither the requests nor the Nouveau button', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());

    expect(array_column(MobileTabs::tabs(), 'label'))->toBe(['Accueil', 'Factures']);

    $this->get('/app')->assertOk()->assertSee('fo-tabbar', false)->assertDontSee('Nouvelle facture');
});

it('does not show the tab bar on the login page', function () {
    $this->get('/app/login')->assertOk()->assertDontSee('fo-tabbar', false);
});

it('stacks tables into cards on phones', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create())
        ->get(InvoiceResource::getUrl('index'))
        ->assertOk()
        ->assertSee('fi-ta-table-stacked-on-mobile', false);
});
