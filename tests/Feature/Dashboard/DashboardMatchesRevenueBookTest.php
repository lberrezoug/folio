<?php

use App\Filament\Pages\RevenueBookPage;
use App\Filament\Resources\Payments\Widgets\RevenueByMonth;
use App\Filament\Widgets\CeilingGauge;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\DashboardMetrics;
use App\Support\Money;
use App\Support\RevenueBook;
use App\Support\RevenueBookCsv;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

it('shows the same annual revenue everywhere, to the dinar', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
    $this->actingAs(missionOwner());
    $invoice = Invoice::factory()->issued()->create(['total' => '9000000.00']);

    foreach ([
        ['2026-01-01', '100000.01'], ['2026-01-31', '0.99'], ['2026-02-28', '333333.33'],
        ['2026-06-15', '250000'], ['2026-12-31', '1.01'], ['2025-12-31', '777777'], ['2027-01-01', '888888'],
    ] as [$date, $amount]) {
        Payment::factory()->for($invoice)->create(['paid_on' => $date, 'amount' => $amount]);
    }
    Payment::factory()->for($invoice)->cancelled()->create(['paid_on' => '2026-04-04', 'amount' => '55555']);

    $expected = '683335.34';
    $book = app(RevenueBook::class)->forPeriod(2026);
    $csv = app(RevenueBookCsv::class)->render($book);

    expect((string) app(DashboardMetrics::class)->yearCollected(CarbonImmutable::today()))->toBe($expected)
        ->and((string) $book['total'])->toBe($expected)
        ->and($csv)->toContain("TOTAL;;;;;{$expected}");

    Livewire::test(CeilingGauge::class)->assertSee(Money::number($expected, 0));
    Livewire::test(RevenueBookPage::class)->assertSee(Money::format($expected));
    Livewire::test(RevenueByMonth::class)->assertSee(Money::format($expected));
});
