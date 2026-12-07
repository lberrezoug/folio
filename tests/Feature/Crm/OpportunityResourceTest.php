<?php

use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\Companies\RelationManagers\OpportunitiesRelationManager;
use App\Filament\Resources\Opportunities\OpportunityResource;
use App\Filament\Resources\Opportunities\Pages\CreateOpportunity;
use App\Filament\Resources\Opportunities\Pages\EditOpportunity;
use App\Filament\Resources\PipelineStages\Pages\ManagePipelineStages;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\User;
use Brick\Math\BigDecimal;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

function stageId(string $name): int
{
    return PipelineStage::query()->where('name', $name)->value('id');
}

it('creates an opportunity at the Contacted stage with an exact amount', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create();
    $contact = Contact::factory()->for($company)->create();

    Livewire::test(CreateOpportunity::class)
        ->assertSchemaStateSet(['pipeline_stage_id' => stageId('Contacté'), 'probability' => 10])
        ->fillForm([
            'title' => 'Audit réseau siège',
            'company_id' => $company->id,
            'contact_id' => $contact->id,
            'estimated_amount' => '450000.50',
            'probability' => 25,
            'next_action' => 'Appeler le DG',
            'next_action_date' => '2026-11-05',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $opportunity = Opportunity::query()->sole();
    expect($opportunity->stage->name)->toBe('Contacté')
        ->and($opportunity->estimated_amount)->toEqual(BigDecimal::of('450000.50'))
        ->and((string) $opportunity->weightedAmount())->toBe('112500.13')
        ->and($opportunity->position)->not->toBeNull()
        ->and(DB::table('opportunities')->value('estimated_amount'))->toBe('450000.50');
})->skip(fn () => DB::getDriverName() === 'sqlite', 'SQLite renvoie un float pour une colonne decimal');

it('creates an opportunity (all engines)', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create();

    Livewire::test(CreateOpportunity::class)
        ->fillForm(['title' => 'Mission conseil', 'company_id' => $company->id, 'estimated_amount' => '120000'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect((string) Opportunity::query()->sole()->estimated_amount)->toBe('120000.00');
});

it('refuses an amount with three decimals or negative, and an out-of-bounds probability', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create();

    Livewire::test(CreateOpportunity::class)
        ->fillForm(['title' => 'X', 'company_id' => $company->id, 'estimated_amount' => '10.555', 'probability' => 120])
        ->call('create')
        ->assertHasFormErrors(['estimated_amount', 'probability']);

    Livewire::test(CreateOpportunity::class)
        ->fillForm(['title' => 'X', 'company_id' => $company->id, 'estimated_amount' => '-1'])
        ->call('create')
        ->assertHasFormErrors(['estimated_amount']);
});

it('refuses the contact of another company', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create();
    $foreignContact = Contact::factory()->create();

    Livewire::test(CreateOpportunity::class)
        ->fillForm(['title' => 'X', 'company_id' => $company->id])
        ->set('data.contact_id', $foreignContact->id)
        ->call('create')
        ->assertHasFormErrors(['contact_id']);
});

it('requires a date when a next action is entered', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(CreateOpportunity::class)
        ->fillForm(['title' => 'X', 'company_id' => Company::factory()->create()->id, 'next_action' => 'Relancer', 'next_action_date' => null])
        ->call('create')
        ->assertHasFormErrors(['next_action_date']);
});

it('moves the card to the end of the column when the stage changes in the form', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $existing = Opportunity::factory()->inStage('Qualifié')->create();
    $moved = Opportunity::factory()->inStage('Contacté')->create();

    Livewire::test(EditOpportunity::class, ['record' => $moved->getRouteKey()])
        ->fillForm(['pipeline_stage_id' => stageId('Qualifié')])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(bccomp($moved->fresh()->position, $existing->fresh()->position, 10))->toBe(1);
});

it('adds an opportunity from the company record page', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create();

    Livewire::test(OpportunitiesRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
        ->callAction(TestAction::make('create')->table(), ['title' => 'Formation sécurité', 'probability' => 50])
        ->assertHasNoFormErrors();

    expect($company->opportunities()->sole()->title)->toBe('Formation sécurité');
});

it('prevents deleting a stage that holds opportunities', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $used = PipelineStage::query()->where('name', 'Qualifié')->first();
    Opportunity::factory()->inStage('Qualifié')->create()->delete();
    $unused = PipelineStage::factory()->create();

    Livewire::test(ManagePipelineStages::class)
        ->assertTableActionHidden(DeleteAction::class, $used)
        ->callTableAction(DeleteAction::class, $unused);

    expect(PipelineStage::query()->whereKey($unused->id)->exists())->toBeFalse()
        ->and(PipelineStage::query()->whereKey($used->id)->exists())->toBeTrue();
});

it('closes opportunities to the accountant', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());
    $opportunity = Opportunity::factory()->create();

    $this->get(OpportunityResource::getUrl('index'))->assertForbidden();
    $this->get(OpportunityResource::getUrl('create'))->assertForbidden();
    $this->get(OpportunityResource::getUrl('edit', ['record' => $opportunity]))->assertForbidden();
});
