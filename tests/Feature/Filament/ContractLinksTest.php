<?php

use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\Contracts\RelationManagers\ContractsRelationManager;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Models\Company;
use App\Models\Contract;
use App\Models\SalesDocument;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
});

it('lists the contracts of a company on its record page', function () {
    $company = Company::factory()->create();
    $mine = Contract::factory()->for($company)->create();
    $other = Contract::factory()->create();

    Livewire::test(ContractsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other]);
});

it('lists the contracts linked to a quote on its record page', function () {
    $quote = SalesDocument::factory()->create();
    $linked = Contract::factory()->create(['sales_document_id' => $quote->id, 'company_id' => $quote->company_id]);
    $other = Contract::factory()->create();

    Livewire::test(ContractsRelationManager::class, ['ownerRecord' => $quote, 'pageClass' => ViewQuote::class])
        ->assertCanSeeTableRecords([$linked])
        ->assertCanNotSeeTableRecords([$other]);
});
