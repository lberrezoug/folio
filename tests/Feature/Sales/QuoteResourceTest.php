<?php

use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Enums\ServiceUnit;
use App\Filament\Resources\Opportunities\Pages\EditOpportunity;
use App\Filament\Resources\Proformas\Pages\EditProforma;
use App\Filament\Resources\Proformas\ProformaResource;
use App\Filament\Resources\Quotes\Pages\CreateQuote;
use App\Filament\Resources\Quotes\Pages\EditQuote;
use App\Filament\Resources\Quotes\Pages\ListQuotes;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\SalesDocument;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

it('lists quotes, without proformas, for the owner', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $quote = SalesDocument::factory()->create(['subject' => 'Audit réseau']);
    $proforma = SalesDocument::factory()->proforma()->create(['subject' => 'Proforma réseau']);

    Livewire::test(ListQuotes::class)
        ->assertCanSeeTableRecords([$quote])
        ->assertCanNotSeeTableRecords([$proforma]);
});

it('creates a draft quote whose total is computed server-side', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create();
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateQuote::class)
        ->assertSchemaStateSet(['validity_days' => 30])
        ->fillForm([
            'company_id' => $company->id,
            'subject' => 'Diagnostic du SI',
            'lines' => [
                ['description' => 'Diagnostic du SI', 'quantity' => '1', 'unit' => ServiceUnit::Flat->value, 'unit_price' => '250000'],
                ['description' => 'Accompagnement', 'quantity' => '2.5', 'unit' => ServiceUnit::Day->value, 'unit_price' => '83300.33'],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    $quote = SalesDocument::query()->sole();

    expect($quote->type)->toBe(SalesDocumentType::Quote)
        ->and($quote->status)->toBe(SalesDocumentStatus::Draft)
        ->and($quote->number)->toBeNull()
        ->and($quote->lines)->toHaveCount(2)
        ->and((string) $quote->total)->toBe('458250.83')
        ->and($quote->payment_terms)->toContain('Acompte de 40 %');
});

it('refuses a contact or an opportunity from another company', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create();
    $foreignContact = Contact::factory()->create();
    $foreignOpportunity = Opportunity::factory()->create();
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateQuote::class)
        ->fillForm([
            'company_id' => $company->id,
            'contact_id' => $foreignContact->id,
            'opportunity_id' => $foreignOpportunity->id,
            'subject' => 'Audit',
            'lines' => [['description' => 'Audit', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '1000']],
        ])
        ->call('create')
        ->assertHasFormErrors(['contact_id', 'opportunity_id']);

    $undoRepeaterFake();
});

it('refuses a zero quantity or a price with three decimals', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateQuote::class)
        ->fillForm([
            'company_id' => Company::factory()->create()->id,
            'subject' => 'Audit',
            'lines' => [['description' => 'Audit', 'quantity' => '0', 'unit' => 'flat', 'unit_price' => '10.555']],
        ])
        ->call('create')
        ->assertHasFormErrors(['lines.0.quantity', 'lines.0.unit_price']);

    $undoRepeaterFake();
});

it('prefills the quote from an opportunity', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $opportunity = Opportunity::factory()
        ->for($company = Company::factory()->create())
        ->create(['title' => 'Schéma directeur', 'contact_id' => Contact::factory()->for($company)]);

    Livewire::test(EditOpportunity::class, ['record' => $opportunity->id])
        ->assertActionHasUrl('createQuote', QuoteResource::getUrl('create', ['opportunity' => $opportunity->id]));

    Livewire::withQueryParams(['opportunity' => $opportunity->id])
        ->test(CreateQuote::class)
        ->assertSchemaStateSet([
            'company_id' => $company->id,
            'contact_id' => $opportunity->contact_id,
            'opportunity_id' => $opportunity->id,
            'subject' => 'Schéma directeur',
        ]);
});

it('copies the catalog service into the line', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $service = Service::factory()->create(['name' => 'Journée de conseil', 'description' => null, 'unit' => ServiceUnit::Day, 'unit_price' => '83300']);
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateQuote::class)
        ->fillForm(['lines' => [['service_id' => $service->id]]])
        ->assertSchemaStateSet([
            'lines.0.description' => 'Journée de conseil',
            'lines.0.unit' => ServiceUnit::Day,
            'lines.0.unit_price' => '83300.00',
        ]);

    $undoRepeaterFake();
});

it('writes the description of the service under its name, in the language of the client', function (?string $locale, string $expected) {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create(['locale' => $locale]);
    $service = Service::factory()->create(['name' => 'Audit', 'description' => "Controle complet.\nNon compris : les corrections.",
        'translations' => ['en' => ['name' => 'Review', 'description' => "Full check.\nNot included: the fixes."]]]);
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateQuote::class)
        ->fillForm(['company_id' => $company->id])
        ->fillForm(['lines' => [['service_id' => $service->id]]])
        ->assertSchemaStateSet(['lines.0.description' => $expected]);

    $undoRepeaterFake();
})->with([
    'French' => ['fr', "Audit\nControle complet.\nNon compris : les corrections."],
    'English' => ['en', "Review\nFull check.\nNot included: the fixes."],
]);

it('issues a draft from its page', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $quote = SalesDocument::factory()->hasLines(1)->create();

    Livewire::test(EditQuote::class, ['record' => $quote->id])
        ->callAction('issue')
        ->assertNotified();

    expect($quote->fresh()->number)->toBe('DEV-2026-001')
        ->and($quote->fresh()->status)->toBe(SalesDocumentStatus::Sent);
});

it('marks a sent quote as refused', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $quote = SalesDocument::factory()->issued()->create();

    Livewire::test(EditQuote::class, ['record' => $quote->id])
        ->assertActionHidden('issue')
        ->callAction('refuse');

    expect($quote->fresh()->status)->toBe(SalesDocumentStatus::Refused);
});

it('opens an accepted quote read-only and creates its proforma', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $quote = SalesDocument::factory()->accepted()->hasLines(1)->create();

    $this->get(QuoteResource::getUrl('edit', ['record' => $quote]))->assertForbidden();
    $this->get(QuoteResource::getUrl('view', ['record' => $quote]))->assertOk();

    Livewire::test(ViewQuote::class, ['record' => $quote->id])
        ->assertActionHidden('refuse')
        ->callAction('createProforma');

    $proforma = SalesDocument::query()->ofType(SalesDocumentType::Proforma)->sole();

    expect($proforma->source_quote_id)->toBe($quote->id);

    Livewire::test(EditProforma::class, ['record' => $proforma->id])
        ->callAction('issue');

    expect($proforma->fresh()->number)->toBe('PRO-2026-001');
    $this->get(ProformaResource::getUrl('view', ['record' => $proforma]))->assertOk()->assertSee('PRO-2026-001');
});

it('closes quotes to the accountant', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());
    $draft = SalesDocument::factory()->create();

    $this->get(QuoteResource::getUrl('index'))->assertForbidden();
    $this->get(QuoteResource::getUrl('view', ['record' => $draft]))->assertForbidden();
    $this->get(QuoteResource::getUrl('edit', ['record' => $draft]))->assertForbidden();
});

it('downloads the quote PDF', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $quote = SalesDocument::factory()->issued()->hasLines(1)->create(['number' => 'DEV-2026-042']);

    Livewire::test(ViewQuote::class, ['record' => $quote->id])
        ->callAction('downloadPdf')
        ->assertFileDownloaded('DEV-2026-042.pdf');
});

it('refuses to save a quote accepted in the meantime', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $quote = SalesDocument::factory()->issued()->hasLines(1)->create(['subject' => 'Avant']);

    $page = Livewire::test(EditQuote::class, ['record' => $quote->id])
        ->fillForm(['subject' => 'Après']);

    $quote->forceFill(['status' => SalesDocumentStatus::Accepted])->save();

    // Livewire reloads the record and Filament rechecks the `update` policy.
    $page->call('save')->assertForbidden();

    expect($quote->fresh()->subject)->toBe('Avant');
});

it('does not open a proforma through the quotes URL', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $proforma = SalesDocument::factory()->proforma()->create();

    $this->get(QuoteResource::getUrl('view', ['record' => $proforma]))->assertNotFound();
});
