<?php

use App\Actions\Billing\IssueCreditNote;
use App\Actions\Billing\IssueInvoice;
use App\Actions\Billing\RecordPayment;
use App\Enums\ApiAbility;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentMethod;
use App\Exceptions\LockedDocumentException;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Models\ApiReference;
use App\Models\ApiRemoval;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Pdf\InvoicePdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    config(['folio.api.rate_per_minute' => 1000, 'folio.api.writes_per_minute' => 1000]);
    apiEnable();
    [, $this->writer] = apiToken([ApiAbility::InvoiceDrafts]);
    [, $this->reader] = apiToken([ApiAbility::Invoices]);
    $this->withToken($this->writer);
    $this->company = Company::factory()->create(['api_sharing' => 'always']);
});

afterEach(fn () => File::delete(config('folio.api.seal_path')));

/** @return array<string, mixed> */
function invoiceBody(Company $company, array $overrides = []): array
{
    return [
        'company_id' => $company->public_id,
        'subject' => 'Monthly service',
        'external_reference' => 'INV-1',
        'lines' => [
            ['label' => 'Service', 'quantity' => '2', 'unit' => 'month', 'unit_price' => '1500.50'],
            ['label' => 'Travel', 'quantity' => '1', 'unit' => 'flat'],
        ],
        ...$overrides,
    ];
}

function invoiceError(TestResponse $response, int $status, string $code): void
{
    $response->assertStatus($status)->assertJsonPath('error.code', $code);
}

/** Accepted quote of 10,000.00. */
function invoiceQuote(Company $company): SalesDocument
{
    return SalesDocument::factory()->for($company)
        ->has(SalesDocumentLine::factory()->state(['unit_price' => '10000.00']), 'lines')->accepted()->create();
}

it('creates a plain draft invoice, without number nor amount in the answer', function () {
    $response = $this->postJson('/api/v1/invoices', invoiceBody($this->company))->assertCreated();
    $invoice = Invoice::query()->sole();

    expect($response->json('data'))->toMatchArray([
        'id' => $invoice->public_id, 'company_id' => $this->company->public_id, 'quote_id' => null, 'type' => 'standard',
        'subject' => 'Monthly service', 'status' => 'draft', 'external_reference' => 'INV-1',
    ])
        ->and(array_keys($response->json('data')))->toBe(['id', 'company_id', 'quote_id', 'type', 'subject', 'status', 'external_reference', 'url', 'created_at', 'updated_at'])
        ->and($response->getContent())->not->toContain('1500')->not->toContain('3001')
        ->and($invoice->number)->toBeNull()
        ->and((string) $invoice->total)->toBe('3001.00')
        ->and($invoice->api_token_name)->toBe('Test client')
        ->and($this->company->fresh()->client_since)->toBeNull()
        ->and(DB::table('document_counters')->count())->toBe(0)
        ->and(Activity::query()->where('event', 'api invoice created')->sole()->properties['token'])->toBe('Test client');
});

it('cannot be issued while a price is missing, and uses no number', function () {
    $this->postJson('/api/v1/invoices', invoiceBody($this->company))->assertCreated();
    $invoice = Invoice::query()->sole();

    expect(fn () => app(IssueInvoice::class)->handle($invoice))->toThrow(LockedDocumentException::class);
    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Draft)
        ->and(app(InvoicePdf::class)->invoiceData($invoice->fresh(), null)['rows'][1]['unitPrice'])->toBe(__('client_documents.common.to_complete'));

    // Completed from the form, as the user does.
    $this->actingAs(missionOwner());
    Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->assertSee(__('sales.price_missing'))->assertSee('Test client');
    Livewire::test(ListInvoices::class)->assertSee(__('api.origin.by', ['name' => 'Test client']));
    $page = Livewire::test(EditInvoice::class, ['record' => $invoice->id]);
    $page->set('data.lines.'.array_key_last($page->get('data.lines')).'.unit_price', '499.00')->call('save')->assertHasNoFormErrors();

    app(IssueInvoice::class)->handle($invoice->fresh());
    expect($invoice->fresh()->number)->toEndWith('-001')->and((string) $invoice->fresh()->total)->toBe('3500.00');
});

it('creates the deposit and the balance of an accepted quote with the rules of Folio', function () {
    $quote = invoiceQuote($this->company);
    $url = "/api/v1/quotes/{$quote->public_id}";

    $this->postJson("{$url}/deposit-invoice", ['external_reference' => 'D-1', 'percent' => 30])->assertCreated()
        ->assertJsonPath('data.type', 'deposit')->assertJsonPath('data.quote_id', $quote->public_id);
    $deposit = Invoice::query()->sole();
    expect((string) $deposit->total)->toBe('3000.00');

    // A deposit still in draft holds the balance back.
    invoiceError($this->postJson("{$url}/balance-invoice", ['external_reference' => 'B-1']), 409, 'invalid_state');
    expect(ApiReference::query()->pluck('reference')->all())->toBe(['D-1'])->and(Invoice::query()->count())->toBe(1);

    app(IssueInvoice::class)->handle($deposit);
    $this->postJson("{$url}/balance-invoice", ['external_reference' => 'B-1'])->assertCreated()->assertJsonPath('data.type', 'balance');
    $this->postJson("{$url}/balance-invoice", ['external_reference' => 'B-1'])->assertOk();
    invoiceError($this->postJson("{$url}/balance-invoice", ['external_reference' => 'B-2']), 409, 'invalid_state');

    $balance = Invoice::query()->where('type', InvoiceType::Balance)->sole();
    expect((string) $balance->total)->toBe('7000.00');

    $lines = $this->withToken($this->reader)->getJson("/api/v1/invoices/{$balance->public_id}")->json('data.lines');
    expect($lines[1])->toMatchArray(['unit_price' => '-3000.00', 'total' => '-3000.00', 'deducted_invoice_id' => $deposit->fresh()->public_id])
        ->and($lines[0]['deducted_invoice_id'])->toBeNull();

    app(IssueInvoice::class)->handle($balance);
    $refused = $this->withToken($this->writer)->postJson("{$url}/deposit-invoice", ['external_reference' => 'D-2']);
    invoiceError($refused, 409, 'invalid_state');
    expect($refused->getContent())->not->toContain($quote->number);
});

it('uses the deposit rate of the settings by default', function () {
    $quote = invoiceQuote($this->company);

    $this->postJson("/api/v1/quotes/{$quote->public_id}/deposit-invoice", ['external_reference' => 'D-1'])->assertCreated();

    expect((string) Invoice::query()->sole()->total)->toBe('4000.00');
});

it('refuses to invoice a quote that is not accepted, hidden or unknown', function () {
    $sent = SalesDocument::factory()->for($this->company)->issued()->create();
    $private = invoiceQuote(Company::factory()->create(['api_sharing' => 'never']));

    foreach (['deposit-invoice', 'balance-invoice'] as $kind) {
        invoiceError($this->postJson("/api/v1/quotes/{$sent->public_id}/{$kind}", ['external_reference' => 'A']), 409, 'invalid_state');
        $this->postJson("/api/v1/quotes/{$private->public_id}/{$kind}", ['external_reference' => 'A'])->assertNotFound();
    }

    $this->postJson('/api/v1/invoices', invoiceBody(Company::factory()->create()))->assertNotFound();
    expect(Invoice::query()->count())->toBe(0)->and(ApiReference::query()->count())->toBe(0);
});

it('repeats safely, and refuses a reference used elsewhere or a deleted draft', function () {
    $quote = invoiceQuote($this->company);
    $id = $this->postJson('/api/v1/invoices', invoiceBody($this->company))->json('data.id');

    $this->postJson('/api/v1/invoices', invoiceBody($this->company, ['subject' => 'Other']))->assertOk()
        ->assertJsonPath('data.id', $id)->assertJsonPath('data.subject', 'Monthly service');
    invoiceError($this->postJson('/api/v1/invoices', invoiceBody(Company::factory()->create(['api_sharing' => 'always']))), 409, 'reference_conflict');
    invoiceError($this->postJson("/api/v1/quotes/{$quote->public_id}/deposit-invoice", ['external_reference' => 'INV-1']), 409, 'reference_conflict');

    Invoice::query()->sole()->delete();
    invoiceError($this->postJson('/api/v1/invoices', invoiceBody($this->company)), 410, 'draft_deleted');
    expect(ApiRemoval::query()->sole()->type)->toBe('invoice');
    $this->withToken($this->reader)->getJson('/api/v1/deletions')->assertJsonPath('data.0.id', $id);
});

it('validates its fields', function (string $path, array $body, string $field) {
    $quote = invoiceQuote($this->company);
    $response = $this->postJson(str_replace('{quote}', $quote->public_id, $path), $body);

    invoiceError($response, 422, 'invalid_parameter');
    expect($response->json('error.message'))->toContain($field);
})->with([
    'percent as text' => ['/api/v1/quotes/{quote}/deposit-invoice', ['external_reference' => 'A', 'percent' => '30'], 'percent'],
    'percent 0' => ['/api/v1/quotes/{quote}/deposit-invoice', ['external_reference' => 'A', 'percent' => 0], 'percent'],
    'percent 100' => ['/api/v1/quotes/{quote}/deposit-invoice', ['external_reference' => 'A', 'percent' => 100], 'percent'],
    'amount of a balance' => ['/api/v1/quotes/{quote}/balance-invoice', ['external_reference' => 'A', 'total' => '5'], 'unknown field'],
    'number' => ['/api/v1/invoices', ['number' => 'FAC-2026-001'], 'unknown field'],
]);

it('keeps the permissions of quotes and invoices apart', function () {
    $quote = invoiceQuote($this->company);

    foreach (array_filter(ApiAbility::cases(), fn (ApiAbility $ability): bool => $ability !== ApiAbility::InvoiceDrafts) as $ability) {
        [, $plain] = apiToken([$ability]);
        $this->withToken($plain);
        invoiceError($this->postJson('/api/v1/invoices', invoiceBody($this->company)), 403, 'missing_permission');
        invoiceError($this->postJson("/api/v1/quotes/{$quote->public_id}/deposit-invoice", ['external_reference' => 'A']), 403, 'missing_permission');
        invoiceError($this->postJson("/api/v1/quotes/{$quote->public_id}/balance-invoice", ['external_reference' => 'A']), 403, 'missing_permission');
    }

    $this->withToken($this->writer)->getJson('/api/v1/invoices')->assertForbidden();
    $this->postJson('/api/v1/quotes', [])->assertForbidden();
});

it('returns exact amounts and the state of the payments to the tokens that read invoices only', function () {
    $this->postJson('/api/v1/invoices', invoiceBody($this->company, ['lines' => [['label' => 'A', 'quantity' => '3', 'unit' => 'day', 'unit_price' => '1000.01']]]))->assertCreated();
    $invoice = Invoice::query()->sole();
    app(IssueInvoice::class)->handle($invoice);
    app(RecordPayment::class)->handle($invoice, CarbonImmutable::today(), '1000.02', PaymentMethod::cases()[0]);
    $read = fn (): array => $this->withToken($this->reader)->getJson("/api/v1/invoices/{$invoice->public_id}")->assertOk()->json('data');

    expect($read())->toMatchArray([
        'number' => $invoice->fresh()->number, 'status' => 'partially_paid', 'currency' => 'DZD', 'total' => '3000.03',
        'paid_total' => '1000.02', 'credited_total' => '0.00', 'remaining' => '2000.01', 'issued_on' => now()->toDateString(),
        'lines' => [['description' => 'A', 'quantity' => '3.00', 'unit' => 'day', 'unit_price' => '1000.01', 'total' => '3000.03', 'deducted_invoice_id' => null]],
    ]);

    // The writer alone learns that it is issued, not what was paid.
    $repeated = $this->withToken($this->writer)->postJson('/api/v1/invoices', invoiceBody($this->company))->assertOk();
    expect($repeated->json('data.status'))->toBe('issued')->and($repeated->getContent())->not->toContain('3000.03');

    app(RecordPayment::class)->handle($invoice->fresh(), CarbonImmutable::today(), '2000.01', PaymentMethod::cases()[0]);
    expect($read()['status'])->toBe('paid')->and($read()['remaining'])->toBe('0.00');
});

it('lists a changed invoice again: payment, credit note, overdue', function () {
    $this->travelTo('2027-01-10 09:00:00');
    [, $plain] = apiToken([ApiAbility::Invoices], days: 365);
    $invoices = Invoice::factory()->count(3)->for($this->company)->hasLines(1, ['unit_price' => '1000.00'])->issued()->create();
    $changed = fn (): array => collect($this->withToken($plain)->getJson('/api/v1/invoices?updated_since=2027-03-01')->assertOk()->json('data'))->pluck('status', 'id')->all();
    $this->travelTo('2027-03-20 09:00:00');
    expect($changed())->toBe([]);

    app(RecordPayment::class)->handle($invoices[0]->fresh(), CarbonImmutable::today(), '1000.00', PaymentMethod::cases()[0]);
    app(IssueCreditNote::class)->handle($invoices[1]->fresh(), '1000.00', 'Mistake');
    $this->artisan('folio:refresh-overdue-invoices');

    expect($changed())->toEqual([
        $invoices[0]->public_id => 'paid', $invoices[1]->public_id => 'cancelled', $invoices[2]->public_id => 'overdue',
    ]);
});

it('lists the invoices created by hand, never those of a company that is not shared, nor private data', function () {
    $this->company->update(['nif' => '999999999999999', 'notes' => 'SECRET-notes', 'address' => 'SECRET-address']);
    $invoice = Invoice::factory()->for($this->company)->hasLines(1)->issued()->create(['payment_terms' => 'SECRET-terms']);
    $private = Invoice::factory()->for(Company::factory()->create(['api_sharing' => 'never']))->create();
    $this->withToken($this->reader);

    $list = $this->getJson('/api/v1/invoices')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $invoice->public_id);
    $one = $this->getJson("/api/v1/invoices/{$invoice->public_id}")->assertOk();
    $this->getJson("/api/v1/invoices/{$private->public_id}")->assertNotFound();

    expect($list->getContent().$one->getContent())->not->toContain('SECRET')->not->toContain('999999999999999');
});

it('has no route that changes or deletes an invoice', function () {
    $invoice = Invoice::factory()->for($this->company)->create();

    foreach (['putJson', 'patchJson', 'deleteJson', 'postJson'] as $method) {
        $this->{$method}("/api/v1/invoices/{$invoice->public_id}")->assertNotFound();
        $this->{$method}("/api/v1/invoices/{$invoice->public_id}/issue")->assertNotFound();
    }
});
