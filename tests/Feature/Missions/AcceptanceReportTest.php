<?php

use App\Actions\Billing\CreateDepositInvoice;
use App\Actions\Billing\IssueInvoice;
use App\Actions\Missions\CreateMission;
use App\Actions\Missions\CreateMissionBalanceInvoice;
use App\Actions\Missions\LiftReserves;
use App\Actions\Missions\SignAcceptanceReport;
use App\Enums\InvoiceType;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Models\AcceptanceReport;
use App\Models\Mission;
use App\Models\SalesDocument;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

/**
 * @return array{0: SalesDocument, 1: Mission}
 */
function acceptedQuoteMission(): array
{
    $quote = SalesDocument::factory()
        ->hasLines(1, ['description' => 'Audit', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '100000'])
        ->accepted()
        ->create(['subject' => 'Audit réseau']);

    return [$quote, app(CreateMission::class)->handle($quote->company, [], quote: $quote)];
}

function signPv(AcceptanceReport $report, array $data): AcceptanceReport
{
    return app(SignAcceptanceReport::class)->handle($report, $data + ['signed_on' => '2026-06-14'], 'acceptance-reports/pv.pdf');
}

it('completion criterion: an acceptance report signed without reservations offers the balance invoice, deposits deducted', function () {
    [$quote, $mission] = acceptedQuoteMission();
    $deposit = app(CreateDepositInvoice::class)->handle($quote, 40);
    app(IssueInvoice::class)->handle($deposit);
    $report = AcceptanceReport::factory()->for($mission)->create();

    signPv($report, ['decision' => 'accepted']);

    expect(app(CreateMissionBalanceInvoice::class)->proposes($report->fresh()))->toBeTrue();

    $invoice = app(CreateMissionBalanceInvoice::class)->handle($report->fresh());

    expect($invoice->type)->toBe(InvoiceType::Balance)
        ->and($invoice->number)->toBeNull()
        ->and($invoice->mission_id)->toBe($mission->id)
        ->and((string) $invoice->total)->toBe('60000.00');
});

it('does not offer the balance until the reservations are lifted', function () {
    [, $mission] = acceptedQuoteMission();
    $report = AcceptanceReport::factory()->for($mission)->create();

    signPv($report, ['decision' => 'with_reserves', 'reserves' => 'Documentation incomplète', 'reserves_due_on' => '2026-06-30']);

    expect(app(CreateMissionBalanceInvoice::class)->proposes($report->fresh()))->toBeFalse();

    app(LiftReserves::class)->handle($report->fresh(), CarbonImmutable::parse('2026-06-15'));

    expect(app(CreateMissionBalanceInvoice::class)->proposes($report->fresh()))->toBeTrue();
});

it('requires the reservations and their lifting date', function () {
    [, $mission] = acceptedQuoteMission();

    signPv(AcceptanceReport::factory()->for($mission)->create(), ['decision' => 'with_reserves']);
})->throws(MissionException::class, 'Listez les réserves et leur date de levée.');

it('requires the reason for a refusal, and a refusal offers nothing', function () {
    [, $mission] = acceptedQuoteMission();
    $report = AcceptanceReport::factory()->for($mission)->create();

    expect(fn () => signPv($report, ['decision' => 'refused']))
        ->toThrow(MissionException::class, 'Indiquez le motif du refus.');

    signPv($report, ['decision' => 'refused', 'refusal_reason' => 'Hors périmètre']);

    expect(app(CreateMissionBalanceInvoice::class)->proposes($report->fresh()))->toBeFalse();
});

it('refuses a signature dated in the future', function () {
    [, $mission] = acceptedQuoteMission();

    signPv(AcceptanceReport::factory()->for($mission)->create(), ['decision' => 'accepted', 'signed_on' => '2026-06-20']);
})->throws(MissionException::class, 'La date de signature ne peut pas être dans le futur.');

it('freezes a signed acceptance report', function () {
    [, $mission] = acceptedQuoteMission();
    $report = AcceptanceReport::factory()->for($mission)->create();
    signPv($report, ['decision' => 'accepted']);

    $report->fresh()->update(['deliverables' => 'Autre chose']);
})->throws(LockedDocumentException::class);

it('does not offer the balance without an accepted quote', function () {
    $quote = SalesDocument::factory()->issued()->create();
    $mission = app(CreateMission::class)->handle($quote->company, [], quote: $quote);
    $report = AcceptanceReport::factory()->for($mission)->create();
    signPv($report, ['decision' => 'accepted']);

    expect(app(CreateMissionBalanceInvoice::class)->proposes($report->fresh()))->toBeFalse()
        ->and(fn () => app(CreateMissionBalanceInvoice::class)->handle($report->fresh()))
        ->toThrow(MissionException::class, 'La mission n\'a pas de devis accepté : pas de facture de solde à proposer.');
});

it('no longer offers the balance once the invoice is created', function () {
    [, $mission] = acceptedQuoteMission();
    $report = AcceptanceReport::factory()->for($mission)->create();
    signPv($report, ['decision' => 'accepted']);
    app(CreateMissionBalanceInvoice::class)->handle($report->fresh());

    expect(app(CreateMissionBalanceInvoice::class)->proposes($report->fresh()))->toBeFalse();
});
