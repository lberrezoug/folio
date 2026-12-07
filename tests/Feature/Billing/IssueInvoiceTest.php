<?php

use App\Actions\Billing\IssueInvoice;
use App\Enums\InvoiceStatus;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

function draftInvoice(array $attributes = [], string $amount = '1000'): Invoice
{
    $invoice = Invoice::factory()->create($attributes);
    $invoice->lines()->create(['description' => 'Conseil', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => $amount]);

    return $invoice->fresh();
}

it('assigns the number, date and due date at issuance', function () {
    $invoice = draftInvoice(['payment_term_days' => 30]);

    app(IssueInvoice::class)->handle($invoice);

    expect($invoice->number)->toBe('FAC-2026-001')
        ->and($invoice->status)->toBe(InvoiceStatus::Issued)
        ->and($invoice->issued_on->toDateString())->toBe('2026-06-15')
        ->and($invoice->due_on->toDateString())->toBe('2026-07-15');
});

it('numbers invoices consecutively, without gaps', function () {
    $first = draftInvoice();
    $second = draftInvoice();
    $third = draftInvoice();

    app(IssueInvoice::class)->handle($second);
    app(IssueInvoice::class)->handle($first);
    app(IssueInvoice::class)->handle($third);

    expect([$second->number, $first->number, $third->number])
        ->toBe(['FAC-2026-001', 'FAC-2026-002', 'FAC-2026-003']);
});

it('makes a deposit invoice payable on receipt', function () {
    $invoice = draftInvoice(['type' => 'deposit', 'payment_term_days' => 30]);

    app(IssueInvoice::class)->handle($invoice);

    expect($invoice->due_on->toDateString())->toBe('2026-06-15');
});

it('refuses to issue a zero invoice', function () {
    $invoice = Invoice::factory()->create();

    app(IssueInvoice::class)->handle($invoice);
})->throws(BillingException::class, 'montant');

it('consumes no number when issuance is refused', function () {
    try {
        app(IssueInvoice::class)->handle(Invoice::factory()->create());
    } catch (BillingException) {
    }

    $invoice = draftInvoice();
    app(IssueInvoice::class)->handle($invoice);

    expect($invoice->number)->toBe('FAC-2026-001');
});

it('refuses to issue the same invoice twice', function () {
    $invoice = draftInvoice();
    app(IssueInvoice::class)->handle($invoice);

    app(IssueInvoice::class)->handle($invoice->fresh());
})->throws(LockedDocumentException::class);

it('refuses to issue from a stale copy of the invoice', function () {
    $invoice = draftInvoice();
    $stale = Invoice::query()->find($invoice->id);
    app(IssueInvoice::class)->handle($invoice);

    app(IssueInvoice::class)->handle($stale);
})->throws(LockedDocumentException::class);

it('advances the opportunity to the "Invoiced" stage', function () {
    $opportunity = Opportunity::factory()->inStage('Signé')->create();
    $invoice = draftInvoice(['company_id' => $opportunity->company_id, 'opportunity_id' => $opportunity->id]);

    app(IssueInvoice::class)->handle($invoice);

    expect($opportunity->fresh()->stage->name)->toBe('Facturé');
});

it('does not move back an opportunity that is already paid', function () {
    $opportunity = Opportunity::factory()->inStage('Payé')->create();
    $invoice = draftInvoice(['company_id' => $opportunity->company_id, 'opportunity_id' => $opportunity->id]);

    app(IssueInvoice::class)->handle($invoice);

    expect($opportunity->fresh()->stage->name)->toBe('Payé');
});

it('finds the "Invoiced" and "Paid" stages by position, not by label', function () {
    PipelineStage::query()->where('name', 'Facturé')->update(['name' => 'Facture envoyée']);

    expect(PipelineStage::invoiced()->name)->toBe('Facture envoyée')
        ->and(PipelineStage::paid()->name)->toBe('Payé');
});
