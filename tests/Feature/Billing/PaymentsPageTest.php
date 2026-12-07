<?php

use App\Enums\PaymentMethod;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Payments\Widgets\RevenueByMonth;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
    $this->invoice = Invoice::factory()->issued()->create(['total' => '9000000.00']);
});

it('lists collections, without cancelled payments by default, to the owner and the accountant', function (bool $accountant) {
    $factory = User::factory()->withAppAuthentication();
    $this->actingAs(($accountant ? $factory->accountant() : $factory)->create());
    $active = Payment::factory()->for($this->invoice)->create();
    $cancelled = Payment::factory()->for($this->invoice)->cancelled()->create();

    Livewire::test(ListPayments::class)
        ->assertCanSeeTableRecords([$active])
        ->assertCanNotSeeTableRecords([$cancelled])
        ->filterTable('cancelled', true)
        ->assertCanSeeTableRecords([$cancelled]);
})->with(['propriétaire' => false, 'comptable' => true]);

it('filters by period and payment method', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $may = Payment::factory()->for($this->invoice)->create(['paid_on' => '2026-05-10', 'method' => PaymentMethod::Cheque]);
    $june = Payment::factory()->for($this->invoice)->create(['paid_on' => '2026-06-02', 'method' => PaymentMethod::Transfer]);

    Livewire::test(ListPayments::class)
        ->filterTable('paid_on', ['from' => '2026-06-01', 'until' => '2026-06-30'])
        ->assertCanSeeTableRecords([$june])
        ->assertCanNotSeeTableRecords([$may])
        ->resetTableFilters()
        ->filterTable('method', PaymentMethod::Cheque->value)
        ->assertCanSeeTableRecords([$may])
        ->assertCanNotSeeTableRecords([$june]);
});

it('filters by client', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $mine = Payment::factory()->for($this->invoice)->create();
    $other = Payment::factory()->create();

    Livewire::test(ListPayments::class)
        ->filterTable('company', $this->invoice->company_id)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other]);
});

it('offers no direct creation or editing of a payment', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    $this->get(PaymentResource::getUrl('index'))->assertOk();
    expect(PaymentResource::hasPage('create'))->toBeFalse()
        ->and(PaymentResource::hasPage('edit'))->toBeFalse();
});

it('shows the monthly and annual totals of the chosen year', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    Payment::factory()->for($this->invoice)->create(['paid_on' => '2026-03-01', 'amount' => '250000']);
    Payment::factory()->for($this->invoice)->create(['paid_on' => '2025-11-01', 'amount' => '70000']);

    Livewire::test(RevenueByMonth::class)
        ->assertSee('Mars')
        ->assertSee("250\u{202F}000,00")
        ->assertSee('IFU')
        ->assertDontSee("70\u{202F}000,00")
        ->set('year', 2025)
        ->assertSee("70\u{202F}000,00");
});

it('downloads the attachment of a payment, including for the accountant', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());
    $path = 'payment-proofs/0f5e2a2e-6d0b-4a8e-9a55-1d2b3c4d5e6f.pdf';
    Storage::disk('local')->put($path, '%PDF-1.4');
    $payment = Payment::factory()->for($this->invoice)->create(['attachment_path' => $path]);

    Livewire::test(ListPayments::class)
        ->callAction(TestAction::make('downloadAttachment')->table($payment))
        ->assertFileDownloaded("{$this->invoice->number}-paiement-{$payment->id}.pdf");
});
