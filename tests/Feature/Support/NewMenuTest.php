<?php

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\User;
use Filament\Facades\Filament;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('offers the Nouveau menu to the owner, with the allowed creations', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create())
        ->get('/app')
        ->assertOk()
        ->assertSee('Nouveau devis')
        ->assertSee('Nouveau prospect')
        ->assertSee(QuoteResource::getUrl('create'), false)
        ->assertSee(CompanyResource::getUrl('create'), false);
});

it('does not show the Nouveau menu to the accountant', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create())
        ->get('/app')
        ->assertOk()
        ->assertDontSee('Nouveau devis')
        ->assertDontSee('Nouveau prospect');
});
