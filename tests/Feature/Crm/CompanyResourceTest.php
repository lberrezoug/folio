<?php

use App\Enums\LegalForm;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\Companies\RelationManagers\ContactsRelationManager;
use App\Models\Company;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('shows the list, record page and form to the owner', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create();

    $this->get(CompanyResource::getUrl('index'))->assertOk()->assertSee($company->legal_name);
    $this->get(CompanyResource::getUrl('view', ['record' => $company]))->assertOk();
    $this->get(CompanyResource::getUrl('edit', ['record' => $company]))->assertOk();
    $this->get(CompanyResource::getUrl('create'))->assertOk();
});

it('creates a company and encrypts the NIF and notes', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(CreateCompany::class)
        ->fillForm([
            'legal_name' => 'Sonatrach Digital',
            'legal_form' => LegalForm::Spa->value,
            'nif' => '000116001234567',
            'proforma_required' => true,
            'observed_payment_days' => 60,
            'notes' => 'Décideur : DG, budget voté en janvier.',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $company = Company::query()->sole();
    expect($company->nif)->toBe('000116001234567')
        ->and($company->proforma_required)->toBeTrue()
        ->and($company->legal_form)->toBe(LegalForm::Spa);

    $raw = DB::table('companies')->where('id', $company->id)->first(['nif', 'notes']);
    expect($raw->nif)->not->toContain('000116001234567')
        ->and($raw->notes)->not->toContain('Décideur');
});

it('validates the company name and the NIF format', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(CreateCompany::class)
        ->fillForm(['legal_name' => '', 'nif' => 'ABC'])
        ->call('create')
        ->assertHasFormErrors(['legal_name' => 'required', 'nif' => 'regex']);
});

it('edits then soft-deletes a company', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create();

    Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->fillForm(['legal_name' => 'Nouveau nom'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->callAction(DeleteAction::class);

    $this->assertSoftDeleted($company);
    expect(Company::withTrashed()->find($company->id)->legal_name)->toBe('Nouveau nom');
});

it('adds a contact from the company record page', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create();

    Livewire::test(ContactsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
        ->callAction(TestAction::make('create')->table(), ['last_name' => 'Benali', 'first_name' => 'Amina'])
        ->assertHasNoFormErrors();

    expect($company->contacts()->sole()->full_name)->toBe('Amina Benali');
});

it('closes companies to the accountant', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());
    $company = Company::factory()->create();

    $this->get(CompanyResource::getUrl('index'))->assertForbidden();
    $this->get(CompanyResource::getUrl('view', ['record' => $company]))->assertForbidden();
    $this->get(CompanyResource::getUrl('create'))->assertForbidden();
    $this->get(CompanyResource::getUrl('edit', ['record' => $company]))->assertForbidden();
});
