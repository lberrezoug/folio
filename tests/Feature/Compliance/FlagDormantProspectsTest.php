<?php

use App\Actions\Compliance\AnonymizeContact;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\Invoice;
use App\Models\User;
use App\Settings\ComplianceSettings;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

function dormantProspect(string $lastInteraction, array $attributes = []): Contact
{
    $contact = Contact::factory()->create($attributes + ['created_at' => '2020-01-01 09:00']);
    Interaction::factory()->for($contact)->create(['occurred_at' => $lastInteraction]);

    return $contact;
}

function runDormantFlag(): void
{
    test()->artisan('folio:flag-dormant-prospects')->assertSuccessful();
}

it('flags a prospect with no interaction for more than 3 years', function () {
    $dormant = dormantProspect('2023-06-01 10:00');
    $recent = dormantProspect('2023-07-01 10:00');

    runDormantFlag();

    expect($dormant->fresh()->retention_flagged_at)->not->toBeNull()
        ->and($recent->fresh()->retention_flagged_at)->toBeNull();
});

it('relies on the creation date when the prospect has no interaction', function () {
    $old = Contact::factory()->create(['created_at' => '2022-01-01 09:00']);
    $new = Contact::factory()->create(['created_at' => '2025-01-01 09:00']);

    runDormantFlag();

    expect($old->fresh()->retention_flagged_at)->not->toBeNull()
        ->and($new->fresh()->retention_flagged_at)->toBeNull();
});

it('does not flag a contact whose company has an issued invoice', function () {
    $client = dormantProspect('2020-06-01 10:00');
    Invoice::factory()->for($client->company)->issued()->create();
    $withDraftOnly = dormantProspect('2020-06-01 10:00');
    Invoice::factory()->for($withDraftOnly->company)->create();

    runDormantFlag();

    expect($client->fresh()->retention_flagged_at)->toBeNull()
        ->and($withDraftOnly->fresh()->retention_flagged_at)->not->toBeNull();
});

it('does not flag an already anonymised contact', function () {
    $contact = dormantProspect('2020-06-01 10:00');
    app(AnonymizeContact::class)->handle($contact);

    runDormantFlag();

    expect($contact->fresh()->retention_flagged_at)->toBeNull();
});

it('removes the flag when the prospect gets back in touch', function () {
    $contact = dormantProspect('2020-06-01 10:00');
    runDormantFlag();
    Interaction::factory()->for($contact)->create(['occurred_at' => '2026-06-10 10:00']);

    runDormantFlag();

    expect($contact->fresh()->retention_flagged_at)->toBeNull();
});

it('keeps the date of the first flag from one night to the next', function () {
    $contact = dormantProspect('2020-06-01 10:00');
    runDormantFlag();
    $flaggedAt = $contact->fresh()->retention_flagged_at;

    $this->travel(1)->days();
    runDormantFlag();

    expect($contact->fresh()->retention_flagged_at->equalTo($flaggedAt))->toBeTrue();
});

it('follows the configured duration', function () {
    $settings = app(ComplianceSettings::class);
    $settings->prospect_retention_months = 12;
    $settings->save();
    $contact = dormantProspect('2025-05-01 10:00');

    runDormantFlag();

    expect($contact->fresh()->retention_flagged_at)->not->toBeNull();
});

it('does not modify the contact record or its log', function () {
    $contact = dormantProspect('2020-06-01 10:00');
    $updatedAt = $contact->fresh()->updated_at;

    runDormantFlag();

    expect($contact->fresh()->updated_at->equalTo($updatedAt))->toBeTrue();
});

it('is scheduled every night', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'folio:flag-dormant-prospects'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('30 0 * * *');
});

it('filters contacts to anonymise in the list', function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $flagged = dormantProspect('2020-06-01 10:00');
    $active = dormantProspect('2026-06-01 10:00', ['company_id' => Company::factory()]);
    runDormantFlag();

    Livewire::test(ListContacts::class)
        ->assertSee('À anonymiser')
        ->filterTable('retention_flagged')
        ->assertCanSeeTableRecords([$flagged])
        ->assertCanNotSeeTableRecords([$active]);
});
