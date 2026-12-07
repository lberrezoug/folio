<?php

use App\Models\Invoice;
use App\Models\Payment;
use App\Settings\TaxSettings;
use App\Support\RevenueLedger;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
    $this->invoice = Invoice::factory()->issued()->create(['total' => '9000000.00']);
});

function collected(Invoice $invoice, string $paidOn, string $amount): Payment
{
    return Payment::factory()->for($invoice)->create(['paid_on' => $paidOn, 'amount' => $amount]);
}

it('sums collections by payment month, excluding cancelled payments', function () {
    collected($this->invoice, '2026-01-31', '100000.50');
    collected($this->invoice, '2026-03-01', '200000');
    collected($this->invoice, '2026-03-20', '50000');
    collected($this->invoice, '2025-12-31', '999999');
    Payment::factory()->for($this->invoice)->cancelled()->create(['paid_on' => '2026-03-05', 'amount' => '70000']);

    $ledger = app(RevenueLedger::class)->forYear(2026);

    expect($ledger['months'])->toHaveCount(12)
        ->and($ledger['months'][0]['label'])->toBe('Janvier')
        ->and((string) $ledger['months'][0]['collected'])->toBe('100000.50')
        ->and((string) $ledger['months'][1]['collected'])->toBe('0.00')
        ->and((string) $ledger['months'][1]['cumulative'])->toBe('100000.50')
        ->and((string) $ledger['months'][2]['collected'])->toBe('250000.00')
        ->and((string) $ledger['months'][2]['cumulative'])->toBe('350000.50')
        ->and((string) $ledger['months'][2]['ifu'])->toBe('1250.00')
        ->and((string) $ledger['months'][2]['remaining'])->toBe('4649999.50')
        ->and((string) $ledger['total'])->toBe('350000.50');
});

it('counts the December 31st payment in its own year, Algiers time', function () {
    collected($this->invoice, '2025-12-31', '1000');

    expect((string) app(RevenueLedger::class)->forYear(2025)['months'][11]['collected'])->toBe('1000.00')
        ->and((string) app(RevenueLedger::class)->forYear(2026)['total'])->toBe('0.00');
});

it('applies the annual IFU minimum and the settings ceiling', function () {
    $settings = app(TaxSettings::class);
    $settings->annual_revenue_ceiling = '1000000.00';
    $settings->save();
    collected($this->invoice, '2026-02-10', '1200000');

    $ledger = app(RevenueLedger::class)->forYear(2026);

    expect((string) $ledger['ifuDue'])->toBe('10000.00')
        ->and((string) $ledger['remaining'])->toBe('-200000.00')
        ->and($ledger['ceilingExceeded'])->toBeTrue();
});

it('rounds the IFU to the cent', function () {
    collected($this->invoice, '2026-02-10', '3000001');

    expect((string) app(RevenueLedger::class)->forYear(2026)['ifuDue'])->toBe('15000.01');
});
