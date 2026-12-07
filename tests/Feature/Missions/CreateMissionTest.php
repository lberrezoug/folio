<?php

use App\Actions\Missions\CreateMission;
use App\Enums\MissionStatus;
use App\Exceptions\MissionException;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\SalesDocument;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

it('creates a planned mission from a quote', function () {
    $quote = SalesDocument::factory()->accepted()->create(['subject' => 'Audit réseau']);

    $mission = app(CreateMission::class)->handle($quote->company, ['starts_on' => '2026-07-01'], quote: $quote);

    expect($mission->status)->toBe(MissionStatus::Planned)
        ->and($mission->title)->toBe('Audit réseau')
        ->and($mission->sales_document_id)->toBe($quote->id)
        ->and($mission->starts_on?->format('d/m/Y'))->toBe('01/07/2026');
});

it('creates a mission from a contract, with its title', function () {
    $contract = Contract::factory()->issued()->create(['title' => 'Infogérance 2026']);

    $mission = app(CreateMission::class)->handle($contract->company, [], contract: $contract);

    expect($mission->contract_id)->toBe($contract->id)->and($mission->title)->toBe('Infogérance 2026');
});

it('takes the first line\'s price on the quote day as the daily rate', function () {
    $quote = SalesDocument::factory()->create();
    $quote->lines()->create(['description' => 'Cadrage', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '50000']);
    $quote->lines()->create(['description' => 'Régie', 'quantity' => '10', 'unit' => 'day', 'unit_price' => '25000']);

    $mission = app(CreateMission::class)->handle($quote->company, [], quote: $quote->fresh());

    expect((string) $mission->daily_rate)->toBe('25000.00');
});

it('refuses a mission with neither quote nor contract', function () {
    app(CreateMission::class)->handle(Company::factory()->create(), ['title' => 'Seule']);
})->throws(MissionException::class, 'Une mission se rattache à un devis ou à un contrat.');

it('refuses a quote from another company', function () {
    $quote = SalesDocument::factory()->create();

    app(CreateMission::class)->handle(Company::factory()->create(), [], quote: $quote);
})->throws(MissionException::class, 'Le devis n\'appartient pas à l\'entreprise de la mission.');

it('refuses a contact from another company', function () {
    $quote = SalesDocument::factory()->create();
    $stranger = Contact::factory()->create();

    app(CreateMission::class)->handle($quote->company, ['contact_id' => $stranger->id], quote: $quote);
})->throws(MissionException::class, 'Le contact n\'appartient pas à l\'entreprise de la mission.');

it('refuses an addendum as a mission contract', function () {
    $parent = Contract::factory()->issued()->create();
    $addendum = Contract::factory()->addendumOf($parent)->create();

    app(CreateMission::class)->handle($parent->company, [], contract: $addendum);
})->throws(MissionException::class, 'Une mission se rattache au contrat principal, pas à un avenant.');

it('refuses a contract linked to a different quote than the mission\'s', function () {
    $quote = SalesDocument::factory()->create();
    $other = SalesDocument::factory()->create(['company_id' => $quote->company_id]);
    $contract = Contract::factory()->create(['company_id' => $quote->company_id, 'sales_document_id' => $other->id]);

    app(CreateMission::class)->handle($quote->company, [], quote: $quote, contract: $contract);
})->throws(MissionException::class, 'Le contrat est lié à un autre devis que celui de la mission.');

it('refuses a planned end before the start', function () {
    $quote = SalesDocument::factory()->create();

    app(CreateMission::class)->handle($quote->company, ['starts_on' => '2026-07-10', 'planned_end_on' => '2026-07-01'], quote: $quote);
})->throws(MissionException::class, 'La fin prévue ne peut pas précéder le début.');
