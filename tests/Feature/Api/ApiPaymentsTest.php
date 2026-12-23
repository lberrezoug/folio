<?php

use App\Actions\Billing\CancelPayment;
use App\Actions\Billing\IssueCreditNote;
use App\Actions\Billing\RecordPayment;
use App\Enums\PaymentMethod;
use App\Models\Company;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    config(['folio.api.rate_per_minute' => 1000]);
    apiEnable();
    [, $plain] = apiToken(days: 365);
    $this->withToken($plain);
    $this->company = Company::factory()->create(['api_sharing' => 'always']);
});

afterEach(fn () => File::delete(config('folio.api.seal_path')));

function paidInvoice(Company $company): Invoice
{
    $invoice = Invoice::factory()->for($company)->hasLines(1, ['unit_price' => '3000.00'])->issued()->create();
    app(RecordPayment::class)->handle($invoice->fresh(), CarbonImmutable::today(), '1000.50', PaymentMethod::Transfer, 'VIR-42');

    return $invoice->fresh();
}

it('lists payments and credit notes, for all invoices or one', function () {
    $invoice = paidInvoice($this->company);
    $other = paidInvoice($this->company);
    $creditNote = app(IssueCreditNote::class)->handle($invoice, '100.00', 'Discount');

    $payments = $this->getJson('/api/v1/payments')->assertOk()->assertJsonCount(2, 'data');
    expect($payments->json('data.0'))->toMatchArray([
        'invoice_id' => $invoice->public_id, 'paid_on' => now()->toDateString(), 'currency' => 'DZD', 'amount' => '1000.50',
        'method' => 'transfer', 'reference' => 'VIR-42', 'cancelled_at' => null,
    ]);
    $this->getJson("/api/v1/payments?invoice_id={$other->public_id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.invoice_id', $other->public_id);
    $this->getJson('/api/v1/credit-notes')->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', $creditNote->number)->assertJsonPath('data.0.amount', '100.00')->assertJsonPath('data.0.reason', 'Discount');
    $this->getJson("/api/v1/credit-notes?invoice_id={$other->public_id}")->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/payments?invoice_id=x')->assertUnprocessable();
});

it('lists a cancelled payment again, without the reason', function () {
    $this->travelTo('2027-01-10 09:00:00');
    [, $plain] = apiToken(days: 365);
    $this->withToken($plain);
    $company = Company::factory()->create(['api_sharing' => 'always']);
    paidInvoice($company);
    $this->travelTo('2027-03-20 09:00:00');
    $this->getJson('/api/v1/payments?updated_since=2027-03-01')->assertJsonCount(0, 'data');

    app(CancelPayment::class)->handle(Payment::query()->sole(), 'SECRET-reason');

    $response = $this->getJson('/api/v1/payments?updated_since=2027-03-01')->assertJsonCount(1, 'data');
    expect($response->json('data.0.cancelled_at'))->not->toBeNull()->and($response->getContent())->not->toContain('SECRET');
});

it('hides those of a company that is not shared, even by its invoice', function () {
    $hidden = paidInvoice(Company::factory()->create(['api_sharing' => 'never']));
    $deletedCompany = Company::factory()->create(['api_sharing' => 'always']);
    paidInvoice($deletedCompany);
    $deletedCompany->delete();

    $this->getJson('/api/v1/payments')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/payments?invoice_id={$hidden->public_id}")->assertJsonCount(0, 'data');
});

it('has no route that changes or deletes a payment, nor writes a credit note', function () {
    $invoice = paidInvoice($this->company);
    $payment = Payment::query()->sole();

    foreach (['postJson', 'putJson', 'patchJson', 'deleteJson'] as $method) {
        foreach (['payments', "payments/{$payment->public_id}", 'credit-notes', "credit-notes/{$payment->public_id}"] as $path) {
            $this->{$method}('/api/v1/'.$path)->assertNotFound();
        }
    }
    expect(Payment::query()->count())->toBe(1)->and(CreditNote::query()->count())->toBe(0);
});
