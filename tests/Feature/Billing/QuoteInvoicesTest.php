<?php

use App\Actions\Billing\CreateBalanceInvoice;
use App\Actions\Billing\CreateDepositInvoice;
use App\Actions\Billing\IssueCreditNote;
use App\Actions\Billing\IssueInvoice;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Settings\DocumentSettings;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
    $this->quote = SalesDocument::factory()
        ->hasLines(2, ['quantity' => '1', 'unit' => 'flat', 'unit_price' => '100000'])
        ->accepted()
        ->create(['subject' => 'Audit du SI']);
});

function issuedDeposit(SalesDocument $quote, ?int $percent = null): Invoice
{
    $deposit = app(CreateDepositInvoice::class)->handle($quote, $percent);
    app(IssueInvoice::class)->handle($deposit);

    return $deposit->fresh();
}

it('creates a draft deposit invoice at the settings percentage', function () {
    $deposit = app(CreateDepositInvoice::class)->handle($this->quote);
    $line = $deposit->lines->sole();

    expect($deposit->type)->toBe(InvoiceType::Deposit)
        ->and($deposit->status)->toBe(InvoiceStatus::Draft)
        ->and($deposit->number)->toBeNull()
        ->and($deposit->quote_id)->toBe($this->quote->id)
        ->and($deposit->company_id)->toBe($this->quote->company_id)
        ->and($deposit->subject)->toBe('Audit du SI')
        ->and($line->description)->toBe("Acompte de 40 % sur devis {$this->quote->number} — Audit du SI")
        ->and((string) $line->unit_price)->toBe('80000.00')
        ->and((string) $deposit->total)->toBe('80000.00');
});

it('accepts another percentage and rounds to the cent', function () {
    $quote = SalesDocument::factory()->hasLines(1, ['quantity' => '1', 'unit' => 'flat', 'unit_price' => '100000.05'])->accepted()->create();

    $deposit = app(CreateDepositInvoice::class)->handle($quote, 30);

    expect((string) $deposit->total)->toBe('30000.02');
});

it('picks up the deposit percentage changed in the settings', function () {
    $settings = app(DocumentSettings::class);
    $settings->deposit_percent = 50;
    $settings->save();

    expect((string) app(CreateDepositInvoice::class)->handle($this->quote)->total)->toBe('100000.00');
});

it('refuses a deposit percentage outside 1 to 99', function (int $percent) {
    app(CreateDepositInvoice::class)->handle($this->quote, $percent);
})->with([0, 100])->throws(BillingException::class);

it('refuses a deposit or balance on a quote that is not accepted', function (string $action) {
    app($action)->handle(SalesDocument::factory()->issued()->create());
})->with([CreateDepositInvoice::class, CreateBalanceInvoice::class])->throws(LockedDocumentException::class);

it('creates the balance invoice with the quote lines and the deduction of each deposit', function () {
    $first = issuedDeposit($this->quote, 30);
    $second = issuedDeposit($this->quote, 10);

    $balance = app(CreateBalanceInvoice::class)->handle($this->quote);
    $deductions = $balance->lines->filter->isDeduction()->values();

    expect($balance->type)->toBe(InvoiceType::Balance)
        ->and($balance->lines)->toHaveCount(4)
        ->and($deductions->pluck('description')->all())->toBe([
            "Déduction acompte {$first->number}",
            "Déduction acompte {$second->number}",
        ])
        ->and((string) $deductions[0]->total)->toBe('-60000.00')
        ->and($deductions[0]->deducted_invoice_id)->toBe($first->id)
        ->and((string) $balance->total)->toBe('120000.00');
});

it('only deducts from a deposit the part not cancelled by a credit note', function () {
    $deposit = issuedDeposit($this->quote);
    app(IssueCreditNote::class)->handle($deposit, '30000', 'Acompte ramené à 25 %');

    $balance = app(CreateBalanceInvoice::class)->handle($this->quote);

    expect((string) $balance->total)->toBe('150000.00');
});

it('does not deduct a deposit that is fully cancelled', function () {
    $deposit = issuedDeposit($this->quote);
    app(IssueCreditNote::class)->handle($deposit, '80000', 'Acompte annulé');

    $balance = app(CreateBalanceInvoice::class)->handle($this->quote);

    expect($balance->lines->filter->isDeduction())->toBeEmpty()
        ->and((string) $balance->total)->toBe('200000.00');
});

it('recomputes the deductions when the balance is issued', function () {
    $balance = app(CreateBalanceInvoice::class)->handle($this->quote);
    $deposit = issuedDeposit($this->quote);

    app(IssueInvoice::class)->handle($balance);

    $balance = $balance->fresh();

    expect($balance->lines->filter->isDeduction()->sole()->deducted_invoice_id)->toBe($deposit->id)
        ->and((string) $balance->total)->toBe('120000.00');
});

it('refuses to issue the balance while a deposit of the quote is a draft', function () {
    $balance = app(CreateBalanceInvoice::class)->handle($this->quote);
    app(CreateDepositInvoice::class)->handle($this->quote);

    app(IssueInvoice::class)->handle($balance);
})->throws(BillingException::class, 'brouillon');

it('refuses a new deposit once the balance is issued', function () {
    app(IssueInvoice::class)->handle(app(CreateBalanceInvoice::class)->handle($this->quote));

    app(CreateDepositInvoice::class)->handle($this->quote);
})->throws(BillingException::class, 'solde');

it('refuses a second balance invoice for the same quote', function () {
    app(CreateBalanceInvoice::class)->handle($this->quote);

    app(CreateBalanceInvoice::class)->handle($this->quote);
})->throws(BillingException::class, 'solde');
