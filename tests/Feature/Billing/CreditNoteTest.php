<?php

use App\Actions\Billing\IssueCreditNote;
use App\Actions\Billing\IssueInvoice;
use App\Actions\Billing\RecordPayment;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Models\Invoice;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
    $this->invoice = Invoice::factory()->issued()->create(['total' => '1000.00']);
});

it('issues a credit note numbered AV- and reduces the remaining balance', function () {
    $creditNote = app(IssueCreditNote::class)->handle($this->invoice, '300', 'Jour non réalisé');

    $invoice = $this->invoice->fresh();

    expect($creditNote->number)->toBe('AV-2026-001')
        ->and($creditNote->issued_on->toDateString())->toBe('2026-06-15')
        ->and($creditNote->reason)->toBe('Jour non réalisé')
        ->and((string) $creditNote->amount)->toBe('300.00')
        ->and($creditNote->isTotal())->toBeFalse()
        ->and((string) $invoice->credited_total)->toBe('300.00')
        ->and((string) $invoice->remaining())->toBe('700.00')
        ->and($invoice->status)->toBe(InvoiceStatus::Issued);
});

it('cancels the invoice when the credit note covers the whole remaining balance with no payment', function () {
    $creditNote = app(IssueCreditNote::class)->handle($this->invoice, '1000', 'Facture émise par erreur');

    expect($creditNote->isTotal())->toBeTrue()
        ->and($this->invoice->fresh()->status)->toBe(InvoiceStatus::Cancelled);
});

it('settles the invoice when payment and credit note cover the total', function () {
    app(RecordPayment::class)->handle($this->invoice, CarbonImmutable::today(), '600', PaymentMethod::Transfer);

    app(IssueCreditNote::class)->handle($this->invoice, '400', 'Remise accordée');

    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid);
});

it('refuses a credit note greater than the remaining balance', function () {
    app(RecordPayment::class)->handle($this->invoice, CarbonImmutable::today(), '600', PaymentMethod::Transfer);

    app(IssueCreditNote::class)->handle($this->invoice, '400.01', 'Trop');
})->throws(BillingException::class, 'restant dû');

it('consumes no number when the credit note is refused', function () {
    try {
        app(IssueCreditNote::class)->handle($this->invoice, '5000', 'Trop');
    } catch (BillingException) {
    }

    expect(app(IssueCreditNote::class)->handle($this->invoice, '100', 'Correct')->number)->toBe('AV-2026-001');
});

it('refuses a zero credit note or one without a reason', function (string $amount, string $reason) {
    app(IssueCreditNote::class)->handle($this->invoice, $amount, $reason);
})->with([['0', 'Motif'], ['100', ' ']])->throws(BillingException::class);

it('refuses a credit note on a draft', function () {
    app(IssueCreditNote::class)->handle(Invoice::factory()->create(['total' => '1000.00']), '100', 'Motif');
})->throws(LockedDocumentException::class);

it('keeps credit note numbering separate from invoice numbering', function () {
    app(IssueCreditNote::class)->handle($this->invoice, '100', 'Motif');

    $invoice = Invoice::factory()->create();
    $invoice->lines()->create(['description' => 'Conseil', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '1000']);
    app(IssueInvoice::class)->handle($invoice);

    expect($invoice->number)->toBe('FAC-2026-001');
});
