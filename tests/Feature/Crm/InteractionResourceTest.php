<?php

use App\Enums\InteractionType;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\Companies\RelationManagers\InteractionsRelationManager;
use App\Filament\Resources\Interactions\InteractionResource;
use App\Filament\Resources\Interactions\Pages\CreateInteraction;
use App\Filament\Resources\Interactions\Pages\EditInteraction;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('records an interaction, copies the company of the contact and encrypts the summary', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $contact = Contact::factory()->create();

    Livewire::test(CreateInteraction::class)
        ->fillForm([
            'contact_id' => $contact->id,
            'occurred_at' => '2026-10-15 10:30:00',
            'type' => InteractionType::Meeting->value,
            'summary' => 'Besoin : audit du réseau, budget 400 000 DA.',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $interaction = Interaction::query()->sole();
    expect($interaction->company_id)->toBe($contact->company_id)
        ->and($interaction->type)->toBe(InteractionType::Meeting)
        ->and($interaction->occurred_at->format('d/m/Y H:i'))->toBe('15/10/2026 10:30');

    expect(DB::table('interactions')->value('summary'))->not->toContain('audit');
});

it('follows the contact when it is changed', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $interaction = Interaction::factory()->create();
    $other = Contact::factory()->create();

    Livewire::test(EditInteraction::class, ['record' => $interaction->getRouteKey()])
        ->fillForm(['contact_id' => $other->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($interaction->fresh()->company_id)->toBe($other->company_id);
});

it('requires contact, type and summary', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(CreateInteraction::class)
        ->fillForm(['contact_id' => null, 'type' => null, 'summary' => ''])
        ->call('create')
        ->assertHasFormErrors(['contact_id' => 'required', 'type' => 'required', 'summary' => 'required']);
});

it('adds an interaction from the company record page', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create();
    $contact = Contact::factory()->for($company)->create();

    Livewire::test(InteractionsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
        ->callAction(TestAction::make('create')->table(), [
            'contact_id' => $contact->id,
            'occurred_at' => now()->format('Y-m-d H:i:s'),
            'type' => InteractionType::Call->value,
            'summary' => 'Relance devis.',
        ])
        ->assertHasNoFormErrors();

    expect($company->interactions()->count())->toBe(1);
});

it('closes interactions to the accountant', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());

    $this->get(InteractionResource::getUrl('index'))->assertForbidden();
    $this->get(InteractionResource::getUrl('create'))->assertForbidden();
});
