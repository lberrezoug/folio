<?php

use App\Filament\Pages\RevenueBookPage;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Payment;
use App\Pdf\RevenueBookPdf;
use App\Support\RevenueBook;
use App\Support\RevenueBookCsv;
use App\Support\RevenueLedger;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
    $this->actingAs(missionOwner());
    $this->company = Company::factory()->create(['legal_name' => '=SOMME(A1)']);
    $this->invoice = Invoice::factory()->issued()->create(['company_id' => $this->company->id, 'total' => '9000000.00']);
    Payment::factory()->for($this->invoice)->create(['paid_on' => '2026-01-31', 'amount' => '100000.50']);
    Payment::factory()->for($this->invoice)->create(['paid_on' => '2026-03-10', 'amount' => '250000']);
    Payment::factory()->for($this->invoice)->create(['paid_on' => '2025-12-31', 'amount' => '999999']);
    Payment::factory()->for($this->invoice)->cancelled()->create(['paid_on' => '2026-03-05', 'amount' => '70000']);
});

it('lists the year\'s receipts by payment date, without cancelled payments', function () {
    $book = app(RevenueBook::class)->forPeriod(2026);

    expect($book['rows'])->toHaveCount(2)
        ->and($book['rows'][0]['date'])->toBe('31/01/2026')
        ->and((string) $book['total'])->toBe('350000.50');
});

it('filters on a month', function () {
    $book = app(RevenueBook::class)->forPeriod(2026, 3);

    expect($book['rows'])->toHaveCount(1)
        ->and((string) $book['total'])->toBe('250000.00');
});

it('matches the yearly total of the monthly ledger (RevenueLedger)', function () {
    expect((string) app(RevenueBook::class)->forPeriod(2026)['total'])
        ->toBe((string) app(RevenueLedger::class)->forYear(2026)['total']);
});

it('exports a CSV with BOM, semicolon, total and formula injection protection', function () {
    $csv = app(RevenueBookCsv::class)->render(app(RevenueBook::class)->forPeriod(2026));
    $lines = preg_split('/\R/', trim(substr($csv, 3)));

    expect(substr($csv, 0, 3))->toBe("\xEF\xBB\xBF")
        ->and($lines[0])->toBe('Date;Facture;Client;Mode;Référence;"Montant (DA)"')
        ->and($lines[1])->toContain("'=SOMME(A1)")
        ->and(end($lines))->toBe('TOTAL;;;;;350000.50');
});

it('generates a PDF', function () {
    $pdf = app(RevenueBookPdf::class)->render(2026, null);

    expect(substr($pdf, 0, 4))->toBe('%PDF');
});

it('shows the page and downloads both exports', function () {
    Livewire::test(RevenueBookPage::class)
        ->assertSee('350')
        ->callAction('exportCsv')
        ->assertFileDownloaded('livre-des-recettes-2026.csv')
        ->callAction('exportPdf')
        ->assertFileDownloaded('livre-des-recettes-2026.pdf');
});

it('falls back to valid values for an absurd year or month', function () {
    Livewire::test(RevenueBookPage::class)
        ->set('year', -99999)->assertSet('year', 2000)
        ->set('year', 9999)->assertSet('year', 2026)
        ->set('month', 13)->assertSet('month', null)
        ->set('month', 3)->assertSet('month', 3);
});

it('remains viewable by the accountant', function () {
    $this->actingAs(missionOwner(accountant: true));

    Livewire::test(RevenueBookPage::class)->assertOk();
});
