<?php

use App\Enums\CeilingLevel;
use App\Enums\SalesDocumentStatus;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\PipelineStage;
use App\Models\SalesDocument;
use App\Settings\TaxSettings;
use App\Support\DashboardMetrics;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
    $this->today = CarbonImmutable::today();
    // Issued on 2026-06-15, due on 2026-07-15 (30 days).
    $this->invoice = Invoice::factory()->issued()->create(['total' => '9000000.00']);
});

function collectPayment(Invoice $invoice, string $paidOn, string $amount): Payment
{
    return Payment::factory()->for($invoice)->create(['paid_on' => $paidOn, 'amount' => $amount]);
}

function setAnnualCeiling(string $amount): void
{
    $settings = app(TaxSettings::class);
    $settings->annual_revenue_ceiling = $amount;
    $settings->save();
}

it('separates the month revenue from the year revenue and ignores cancelled payments', function () {
    collectPayment($this->invoice, '2026-06-02', '100000.50');
    collectPayment($this->invoice, '2026-03-10', '50000');
    collectPayment($this->invoice, '2025-06-10', '999999');
    Payment::factory()->for($this->invoice)->cancelled()->create(['paid_on' => '2026-06-05', 'amount' => '70000']);

    $metrics = app(DashboardMetrics::class);

    expect((string) $metrics->monthCollected($this->today))->toBe('100000.50')
        ->and((string) $metrics->yearCollected($this->today))->toBe('150000.50');
});

it('gives the estimated IFU with the annual minimum', function () {
    collectPayment($this->invoice, '2026-02-10', '1000');

    expect((string) app(DashboardMetrics::class)->ifuDue($this->today))->toBe('10000.00');
});

it('changes alert level exactly at 80%, 95% and above 100%', function (string $collected, CeilingLevel $level) {
    setAnnualCeiling('1000000.00');
    collectPayment($this->invoice, '2026-02-10', $collected);

    expect(app(DashboardMetrics::class)->ceiling($this->today)['level'])->toBe($level);
})->with([
    'below 80 %' => ['799999.99', CeilingLevel::Ok],
    'at 80 %' => ['800000.00', CeilingLevel::Warning],
    'below 95 %' => ['949999.99', CeilingLevel::Warning],
    'at 95 %' => ['950000.00', CeilingLevel::Danger],
    'at 100 %' => ['1000000.00', CeilingLevel::Danger],
    'above' => ['1000000.01', CeilingLevel::Exceeded],
]);

it('computes the remainder under the ceiling and the truncated percentage', function () {
    setAnnualCeiling('1000000.00');
    collectPayment($this->invoice, '2026-02-10', '799999.99');

    $ceiling = app(DashboardMetrics::class)->ceiling($this->today);

    expect((string) $ceiling['remaining'])->toBe('200000.01')
        ->and((string) $ceiling['percent'])->toBe('79.9');
});

it('weights the pipeline of open opportunities only', function () {
    $open = PipelineStage::factory()->create();
    $won = PipelineStage::factory()->create(['is_won' => true]);
    $lost = PipelineStage::factory()->create(['is_lost' => true]);
    Opportunity::factory()->create(['pipeline_stage_id' => $open->id, 'estimated_amount' => '100000', 'probability' => 50]);
    Opportunity::factory()->create(['pipeline_stage_id' => $open->id, 'estimated_amount' => '200000', 'probability' => 25]);
    Opportunity::factory()->create(['pipeline_stage_id' => $won->id, 'estimated_amount' => '900000', 'probability' => 100]);
    Opportunity::factory()->create(['pipeline_stage_id' => $lost->id, 'estimated_amount' => '900000', 'probability' => 10]);

    expect((string) app(DashboardMetrics::class)->weightedPipeline())->toBe('100000.00');
});

it('counts due unpaid invoices without trusting the stored status', function () {
    $partial = Invoice::factory()->issued()->create(['total' => '1000.00', 'payment_term_days' => 30]);
    $partial->forceFill(['paid_total' => '400.00', 'status' => 'partially_paid'])->save();
    $paid = Invoice::factory()->issued()->create(['total' => '1000.00', 'payment_term_days' => 30]);
    $paid->forceFill(['paid_total' => '1000.00', 'status' => 'paid'])->save();
    Invoice::factory()->create(['total' => '1000.00']);

    // Due dates of July 15: on August 1 they are past due, although the status is still "issued".
    $this->travelTo(CarbonImmutable::parse('2026-08-01 10:00', 'Africa/Algiers'));

    $overdue = app(DashboardMetrics::class)->overdue(CarbonImmutable::today());

    // The 9,000,000 DA invoice from beforeEach and the partially paid invoice (600 DA remaining).
    expect($overdue['count'])->toBe(2)
        ->and((string) $overdue['amount'])->toBe('9000600.00');
});

it('excludes an invoice fully covered by a credit note', function () {
    $credited = Invoice::factory()->issued()->create(['total' => '1000.00', 'payment_term_days' => 30]);
    $credited->forceFill(['credited_total' => '1000.00'])->save();
    $this->travelTo(CarbonImmutable::parse('2026-08-01 10:00', 'Africa/Algiers'));

    // Only the beforeEach invoice remains.
    expect(app(DashboardMetrics::class)->overdue(CarbonImmutable::today())['count'])->toBe(1);
});

it('computes the quote conversion rate of the year', function () {
    SalesDocument::factory()->accepted()->create();
    SalesDocument::factory()->issued()->create();
    $refused = SalesDocument::factory()->issued()->create();
    $refused->forceFill(['status' => SalesDocumentStatus::Refused])->save();
    SalesDocument::factory()->issued()->create(['issued_on' => '2025-12-31']);
    SalesDocument::factory()->proforma()->issued()->create();
    SalesDocument::factory()->draft()->create();

    $conversion = app(DashboardMetrics::class)->conversion($this->today);

    expect($conversion['accepted'])->toBe(1)
        ->and($conversion['sent'])->toBe(3)
        ->and((string) $conversion['rate'])->toBe('33.3');
});

it('returns a zero rate without quotes', function () {
    expect(app(DashboardMetrics::class)->conversion($this->today)['rate'])->toBeNull();
});
