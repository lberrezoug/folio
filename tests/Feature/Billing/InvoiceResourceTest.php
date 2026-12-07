<?php

use App\Actions\Billing\CreateBalanceInvoice;
use App\Actions\Billing\CreateDepositInvoice;
use App\Actions\Billing\IssueInvoice;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentMethod;
use App\Enums\ServiceUnit;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Invoices\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SalesDocument;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

function billingUser(bool $accountant = false): User
{
    $factory = User::factory()->withAppAuthentication();

    return ($accountant ? $factory->accountant() : $factory)->create();
}

function issuedInvoice(string $amount = '1000'): Invoice
{
    $invoice = Invoice::factory()->create();
    $invoice->lines()->create(['description' => 'Conseil', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => $amount]);
    app(IssueInvoice::class)->handle($invoice);

    return $invoice->fresh();
}

it('lists invoices to the owner and the accountant', function (bool $accountant) {
    $this->actingAs(billingUser($accountant));
    $invoice = Invoice::factory()->create(['subject' => 'Audit réseau']);

    Livewire::test(ListInvoices::class)->assertCanSeeTableRecords([$invoice]);
})->with(['propriétaire' => false, 'comptable' => true]);

it('creates a draft time-and-materials invoice whose total is computed server-side', function () {
    $this->actingAs(billingUser());
    $company = Company::factory()->create();
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateInvoice::class)
        ->assertSchemaStateSet(['payment_term_days' => 30, 'type' => InvoiceType::Standard->value])
        ->fillForm([
            'company_id' => $company->id,
            'type' => InvoiceType::TimeAndMaterials->value,
            'subject' => 'Régie de juin',
            'lines' => [
                ['description' => '4 jours de conseil, période du 01/06/2026 au 30/06/2026', 'quantity' => '4', 'unit' => ServiceUnit::Day->value, 'unit_price' => '80000'],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    $invoice = Invoice::query()->sole();

    expect($invoice->type)->toBe(InvoiceType::TimeAndMaterials)
        ->and($invoice->status)->toBe(InvoiceStatus::Draft)
        ->and($invoice->number)->toBeNull()
        ->and((string) $invoice->total)->toBe('320000.00');
});

it('does not offer deposit and balance types on manual creation', function () {
    $this->actingAs(billingUser());
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateInvoice::class)
        ->fillForm([
            'company_id' => Company::factory()->create()->id,
            'type' => InvoiceType::Balance->value,
            'subject' => 'Solde',
            'lines' => [['description' => 'Solde', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '1000']],
        ])
        ->call('create')
        ->assertHasFormErrors(['type']);

    $undoRepeaterFake();
});

it('issues an invoice from its record page', function () {
    $this->actingAs(billingUser());
    $invoice = Invoice::factory()->create();
    $invoice->lines()->create(['description' => 'Conseil', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '1000']);

    Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
        ->callAction('issue')
        ->assertNotified();

    expect($invoice->fresh()->number)->toBe('FAC-2026-001');
});

it('allows neither editing nor deleting an issued invoice', function () {
    $this->actingAs(billingUser());
    $invoice = issuedInvoice();

    $this->get(InvoiceResource::getUrl('edit', ['record' => $invoice]))->assertForbidden();

    Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
        ->assertActionHidden('edit')
        ->assertActionHidden('issue');
});

it('deletes a draft', function () {
    $this->actingAs(billingUser());
    $invoice = Invoice::factory()->create();

    Livewire::test(EditInvoice::class, ['record' => $invoice->id])->callAction(DeleteAction::class);

    expect(Invoice::query()->count())->toBe(0);
});

it('records a payment with its attachment on the private disk', function () {
    Storage::fake('local');
    $this->actingAs(billingUser());
    $invoice = issuedInvoice('1000');

    Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
        ->callAction('recordPayment', data: [
            'paid_on' => '2026-06-15',
            'amount' => '400',
            'method' => PaymentMethod::Transfer->value,
            'reference' => 'VIR-2026-42',
            'attachment' => UploadedFile::fake()->create('avis.pdf', 200, 'application/pdf'),
        ])
        ->assertHasNoActionErrors()
        ->assertNotified();

    $payment = Payment::query()->sole();

    expect((string) $payment->amount)->toBe('400.00')
        ->and($payment->reference)->toBe('VIR-2026-42')
        ->and($payment->attachment_path)->toMatch('/^payment-proofs\/[0-9a-f-]{36}\.pdf$/')
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::PartiallyPaid);

    Storage::disk('local')->assertExists($payment->attachment_path);
});

it('refuses an attachment of a type other than PDF, PNG or JPG', function () {
    Storage::fake('local');
    $this->actingAs(billingUser());
    $invoice = issuedInvoice('1000');

    Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
        ->callAction('recordPayment', data: [
            'paid_on' => '2026-06-15',
            'amount' => '400',
            'method' => PaymentMethod::Transfer->value,
            'attachment' => UploadedFile::fake()->create('avis.html', 10, 'text/html'),
        ])
        ->assertHasActionErrors(['attachment']);

    expect(Payment::query()->count())->toBe(0);
});

it('flags a payment greater than the remaining balance without recording it', function () {
    $this->actingAs(billingUser());
    $invoice = issuedInvoice('1000');

    Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
        ->callAction('recordPayment', data: ['paid_on' => '2026-06-15', 'amount' => '1000.01', 'method' => PaymentMethod::Cash->value])
        ->assertNotified();

    expect(Payment::query()->count())->toBe(0);
});

it('issues a credit note from the invoice record page', function () {
    $this->actingAs(billingUser());
    $invoice = issuedInvoice('1000');

    Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
        ->callAction('issueCreditNote', data: ['amount' => '1000', 'reason' => 'Facture émise par erreur'])
        ->assertNotified();

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Cancelled)
        ->and($invoice->creditNotes()->sole()->number)->toBe('AV-2026-001');
});

it('cancels a payment with a reason from the payments list', function () {
    $this->actingAs(billingUser());
    $invoice = issuedInvoice('1000');
    $payment = Payment::factory()->for($invoice)->create(['amount' => '1000.00']);
    $invoice->refreshBalance();

    Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => ViewInvoice::class])
        ->callAction(TestAction::make('cancel')->table($payment), data: ['reason' => 'Chèque rejeté'])
        ->assertNotified();

    expect($payment->fresh()->isCancelled())->toBeTrue()
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Issued);
});

it('reserves creation, issuance, payments and credit notes to the owner', function () {
    $this->actingAs(billingUser(accountant: true));
    $draft = Invoice::factory()->create();
    $issued = issuedInvoice();

    $this->get(InvoiceResource::getUrl('create'))->assertForbidden();
    Livewire::test(ListInvoices::class)->assertActionHidden(CreateAction::class);
    Livewire::test(ViewInvoice::class, ['record' => $draft->id])->assertActionHidden('issue');
    Livewire::test(ViewInvoice::class, ['record' => $issued->id])
        ->assertActionHidden('recordPayment')
        ->assertActionHidden('issueCreditNote')
        ->assertActionVisible('downloadPdf');
});

it('downloads the invoice PDF, including for the accountant', function () {
    $this->actingAs(billingUser(accountant: true));
    $invoice = issuedInvoice();

    Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
        ->callAction('downloadPdf')
        ->assertFileDownloaded("{$invoice->number}.pdf");
});

it('creates the deposit then the balance from an accepted quote', function () {
    $this->actingAs(billingUser());
    $quote = SalesDocument::factory()->hasLines(1, ['quantity' => '1', 'unit' => 'flat', 'unit_price' => '200000'])->accepted()->create();

    Livewire::test(ViewQuote::class, ['record' => $quote->id])
        ->callAction('createDepositInvoice', data: ['percent' => 30])
        ->assertRedirect();

    $deposit = Invoice::query()->sole();
    expect($deposit->type)->toBe(InvoiceType::Deposit)
        ->and((string) $deposit->total)->toBe('60000.00');

    app(IssueInvoice::class)->handle($deposit);

    Livewire::test(ViewQuote::class, ['record' => $quote->id])
        ->callAction('createBalanceInvoice')
        ->assertRedirect();

    expect((string) Invoice::query()->where('type', InvoiceType::Balance->value)->sole()->total)->toBe('140000.00');
});

it('freezes the company of an invoice created from a quote', function () {
    $this->actingAs(billingUser());
    $quote = SalesDocument::factory()->hasLines(1, ['quantity' => '1', 'unit' => 'flat', 'unit_price' => '200000'])->accepted()->create();
    $deposit = app(CreateDepositInvoice::class)->handle($quote);
    $other = Company::factory()->create();

    Livewire::test(EditInvoice::class, ['record' => $deposit->id])
        ->assertFormFieldDisabled('company_id')
        ->fillForm(['company_id' => $other->id])
        ->call('save');

    expect($deposit->fresh()->company_id)->toBe($quote->company_id);
});

it('does not expose deposit deductions to the form and keeps them on save', function () {
    $this->actingAs(billingUser());
    $quote = SalesDocument::factory()
        ->hasLines(1, ['description' => 'Diagnostic du SI', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '200000'])
        ->accepted()->create();
    app(IssueInvoice::class)->handle(app(CreateDepositInvoice::class)->handle($quote));
    $balance = app(CreateBalanceInvoice::class)->handle($quote);

    $page = Livewire::test(EditInvoice::class, ['record' => $balance->id]);

    expect(collect($page->get('data.lines'))->pluck('description')->values()->all())->toBe(['Diagnostic du SI']);

    $page->fillForm(['subject' => 'Solde du diagnostic'])->call('save')->assertHasNoFormErrors();

    expect((string) $balance->fresh()->total)->toBe('120000.00')
        ->and($balance->fresh()->lines->filter->isDeduction())->toHaveCount(1);
});
