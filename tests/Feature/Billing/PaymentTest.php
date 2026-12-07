<?php

use App\Actions\Billing\CancelPayment;
use App\Actions\Billing\RecordPayment;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Models\Invoice;
use App\Models\Opportunity;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
    $this->invoice = Invoice::factory()->issued()->create(['total' => '1000.00']);
});

function pay(Invoice $invoice, string $amount, string $paidOn = '2026-06-15'): void
{
    app(RecordPayment::class)->handle($invoice, CarbonImmutable::parse($paidOn), $amount, PaymentMethod::Transfer, 'VIR-42');
}

it('records a partial payment', function () {
    pay($this->invoice, '400');

    $invoice = $this->invoice->fresh();
    $payment = $invoice->payments->sole();

    expect($invoice->status)->toBe(InvoiceStatus::PartiallyPaid)
        ->and((string) $invoice->paid_total)->toBe('400.00')
        ->and((string) $invoice->remaining())->toBe('600.00')
        ->and($payment->paid_on->toDateString())->toBe('2026-06-15')
        ->and($payment->method)->toBe(PaymentMethod::Transfer)
        ->and($payment->reference)->toBe('VIR-42');
});

it('marks the invoice "paid" when the remaining balance is settled', function () {
    pay($this->invoice, '400');
    pay($this->invoice, '600');

    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid);
});

it('keeps "overdue" an overdue invoice that is partially paid', function () {
    $this->travelTo(CarbonImmutable::parse('2026-08-01 10:00', 'Africa/Algiers'));

    pay($this->invoice, '400', '2026-08-01');

    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Overdue);
});

it('refuses a payment greater than the remaining balance', function () {
    pay($this->invoice, '400');

    pay($this->invoice, '600.01');
})->throws(BillingException::class, 'restant dû');

it('refuses a zero or negative payment', function (string $amount) {
    pay($this->invoice, $amount);
})->with(['0', '-10'])->throws(BillingException::class);

it('refuses a payment dated in the future', function () {
    pay($this->invoice, '100', '2026-06-16');
})->throws(BillingException::class, 'futur');

it('refuses a payment on a draft', function () {
    pay(Invoice::factory()->create(['total' => '1000.00']), '100');
})->throws(LockedDocumentException::class);

it('refuses a payment on a paid invoice', function () {
    pay($this->invoice, '1000');

    pay($this->invoice, '1');
})->throws(BillingException::class);

it('cancels a payment with a reason and recomputes the status', function () {
    pay($this->invoice, '1000');
    $payment = $this->invoice->payments()->sole();

    app(CancelPayment::class)->handle($payment, 'Virement rejeté par la banque');

    $invoice = $this->invoice->fresh();

    expect($payment->fresh()->isCancelled())->toBeTrue()
        ->and($payment->fresh()->cancellation_reason)->toBe('Virement rejeté par la banque')
        ->and($invoice->status)->toBe(InvoiceStatus::Issued)
        ->and((string) $invoice->paid_total)->toBe('0.00');
});

it('requires a reason to cancel a payment', function () {
    pay($this->invoice, '100');

    app(CancelPayment::class)->handle($this->invoice->payments()->sole(), '  ');
})->throws(BillingException::class, 'motif');

it('advances the opportunity to "Paid" when a non-deposit invoice is settled', function () {
    $opportunity = Opportunity::factory()->inStage('Facturé')->create();
    $invoice = Invoice::factory()->issued()->create(['total' => '1000.00', 'company_id' => $opportunity->company_id, 'opportunity_id' => $opportunity->id]);

    pay($invoice, '1000');

    expect($opportunity->fresh()->stage->name)->toBe('Payé');
});

it('does not mark the deal "Paid" on a deposit payment', function () {
    $opportunity = Opportunity::factory()->inStage('Facturé')->create();
    $deposit = Invoice::factory()->deposit()->issued()->create(['total' => '400.00', 'company_id' => $opportunity->company_id, 'opportunity_id' => $opportunity->id]);

    pay($deposit, '400');

    expect($opportunity->fresh()->stage->name)->toBe('Facturé');
});
