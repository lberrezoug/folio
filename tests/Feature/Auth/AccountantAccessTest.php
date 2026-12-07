<?php

use App\Filament\Pages\PipelineBoard;
use App\Filament\Pages\RevenueBookPage;
use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\DunningDrafts\DunningDraftResource;
use App\Filament\Resources\Interactions\InteractionResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Missions\MissionResource;
use App\Filament\Resources\Opportunities\OpportunityResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\PipelineStages\PipelineStageResource;
use App\Filament\Resources\Proformas\ProformaResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Filament\Resources\Services\ServiceResource;
use App\Filament\Resources\Templates\TemplateResource;
use App\Filament\Widgets\CeilingGauge;
use App\Filament\Widgets\CollectionsByMonth;
use App\Filament\Widgets\MonthSummary;
use App\Filament\Widgets\PipelineByStage;
use App\Filament\Widgets\TodoToday;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;

/*
 * The accountant (read-only) only sees billing: invoices, credit notes,
 * payments, the revenue book and their exports. The CRM, sales,
 * missions, contracts, templates, dunning and the log are closed to them
 * (minimisation, law 18-07).
 */

function accountantUser(): User
{
    return User::factory()->accountant()->withAppAuthentication()->create();
}

it('opens the billing screens to the accountant', function (string $url) {
    $this->actingAs(accountantUser())->get($url)->assertOk();
})->with([
    'factures' => fn () => InvoiceResource::getUrl('index'),
    'paiements' => fn () => PaymentResource::getUrl('index'),
    'livre des recettes' => fn () => RevenueBookPage::getUrl(),
    'tableau de bord' => fn () => route('filament.app.pages.dashboard'),
]);

it('opens the page of an issued invoice to the accountant', function () {
    $invoice = Invoice::factory()->issued()->create();

    $this->actingAs(accountantUser())
        ->get(InvoiceResource::getUrl('view', ['record' => $invoice]))
        ->assertOk();
});

it('closes everything that is not billing to the accountant', function (string $url) {
    $this->actingAs(accountantUser())->get($url)->assertForbidden();
})->with([
    'entreprises' => fn () => CompanyResource::getUrl('index'),
    'contacts' => fn () => ContactResource::getUrl('index'),
    'échanges' => fn () => InteractionResource::getUrl('index'),
    'opportunités' => fn () => OpportunityResource::getUrl('index'),
    'étapes du pipeline' => fn () => PipelineStageResource::getUrl('index'),
    'pipeline' => fn () => PipelineBoard::getUrl(),
    'catalogue' => fn () => ServiceResource::getUrl('index'),
    'devis' => fn () => QuoteResource::getUrl('index'),
    'proformas' => fn () => ProformaResource::getUrl('index'),
    'contrats' => fn () => ContractResource::getUrl('index'),
    'missions' => fn () => MissionResource::getUrl('index'),
    'modèles' => fn () => TemplateResource::getUrl('index'),
    'relances' => fn () => DunningDraftResource::getUrl('index'),
    'journal' => fn () => ActivityResource::getUrl('index'),
]);

it('refuses the accountant the page of a company or a contact', function () {
    $accountant = accountantUser();
    $contact = Contact::factory()->create();

    expect($accountant->can('view', $contact))->toBeFalse()
        ->and($accountant->can('view', $contact->company))->toBeFalse()
        ->and($accountant->can('viewAny', Company::class))->toBeFalse();
});

it('lets the accountant read invoices, credit notes and payments without writing anything', function () {
    $accountant = accountantUser();
    $invoice = Invoice::factory()->issued()->create();
    $payment = Payment::factory()->for($invoice)->create();
    $creditNote = CreditNote::factory()->for($invoice)->create();

    expect($accountant->can('viewAny', Invoice::class))->toBeTrue()
        ->and($accountant->can('view', $invoice))->toBeTrue()
        ->and($accountant->can('viewAny', Payment::class))->toBeTrue()
        ->and($accountant->can('view', $payment))->toBeTrue()
        ->and($accountant->can('viewAny', CreditNote::class))->toBeTrue()
        ->and($accountant->can('view', $creditNote))->toBeTrue()
        ->and($accountant->can('create', Invoice::class))->toBeFalse()
        ->and($accountant->can('issue', $invoice))->toBeFalse()
        ->and($accountant->can('recordPayment', $invoice))->toBeFalse()
        ->and($accountant->can('cancel', $payment))->toBeFalse();
});

it('hides the commercial dashboard widgets from the accountant', function () {
    $this->actingAs(accountantUser());

    expect(PipelineByStage::canView())->toBeFalse()
        ->and(CeilingGauge::canView())->toBeTrue()
        ->and(TodoToday::canView())->toBeTrue()
        ->and(MonthSummary::canView())->toBeTrue()
        ->and(CollectionsByMonth::canView())->toBeTrue();
});

it('shows all widgets to the owner', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    expect(PipelineByStage::canView())->toBeTrue();
});
