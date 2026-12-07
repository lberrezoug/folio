<?php

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Exceptions\LockedDocumentException;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

it('creates a draft invoice without a number', function () {
    $invoice = Invoice::factory()->create();

    expect($invoice->number)->toBeNull()
        ->and($invoice->status)->toBe(InvoiceStatus::Draft)
        ->and($invoice->type)->toBe(InvoiceType::Standard);
});

it('computes the total of the lines without floats', function () {
    $invoice = Invoice::factory()->create();
    $invoice->lines()->create(['description' => 'Conseil', 'quantity' => '1.5', 'unit' => 'day', 'unit_price' => '83300.33']);
    $invoice->lines()->create(['description' => 'Diagnostic', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '250000']);

    expect((string) $invoice->lines()->first()->total)->toBe('124950.50')
        ->and((string) $invoice->fresh()->total)->toBe('374950.50');
});

it('refuses a negative price outside a deposit deduction line', function () {
    $invoice = Invoice::factory()->create();

    $invoice->lines()->create(['description' => 'Remise', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '-1000']);
})->throws(InvalidArgumentException::class);

it('freely edits and deletes a draft', function () {
    $invoice = Invoice::factory()->hasLines(1, ['quantity' => '1', 'unit_price' => '1000'])->create();

    $invoice->update(['subject' => 'Nouvel objet']);
    $invoice->lines()->first()->update(['unit_price' => '2000']);

    expect((string) $invoice->fresh()->total)->toBe('2000.00');

    $invoice->delete();

    expect(Invoice::query()->count())->toBe(0);
});

it('refuses any modification of an issued invoice', function () {
    $invoice = Invoice::factory()->issued()->create();

    $invoice->update(['subject' => 'Objet corrigé']);
})->throws(LockedDocumentException::class, 'La facture');

it('refuses to change the total or number of an issued invoice', function () {
    $invoice = Invoice::factory()->issued()->create();

    $invoice->forceFill(['total' => '1.00', 'number' => 'FAC-2026-999'])->save();
})->throws(LockedDocumentException::class);

it('refuses to delete an issued invoice', function () {
    $invoice = Invoice::factory()->issued()->create();

    $invoice->delete();
})->throws(LockedDocumentException::class);

it('refuses to add, edit or delete a line of an issued invoice', function (string $operation) {
    $invoice = Invoice::factory()->hasLines(1, ['quantity' => '1', 'unit_price' => '1000'])->issued()->create();

    match ($operation) {
        'create' => $invoice->lines()->create(['description' => 'Ajout', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '1']),
        'update' => $invoice->lines()->first()->update(['unit_price' => '1']),
        'delete' => $invoice->lines()->first()->delete(),
    };
})->with(['create', 'update', 'delete'])->throws(LockedDocumentException::class);

it('allows recomputing the status and totals of an issued invoice', function () {
    $invoice = Invoice::factory()->issued()->create(['total' => '1000.00']);

    $invoice->forceFill(['status' => InvoiceStatus::PartiallyPaid, 'paid_total' => '400.00'])->save();

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::PartiallyPaid)
        ->and((string) $invoice->fresh()->remaining())->toBe('600.00');
});

it('computes the remaining balance: total - payments - credit notes', function () {
    $invoice = Invoice::factory()->issued()->create(['total' => '1000.00']);
    $invoice->forceFill(['paid_total' => '300.00', 'credited_total' => '200.00'])->save();

    expect((string) $invoice->remaining())->toBe('500.00');
});

it('refuses any modification or deletion of a credit note', function (string $operation) {
    $creditNote = CreditNote::factory()->create();

    match ($operation) {
        'update' => $creditNote->forceFill(['amount' => '1.00'])->save(),
        'delete' => $creditNote->delete(),
    };
})->with(['update', 'delete'])->throws(LockedDocumentException::class);

it('refuses to edit or delete a payment', function (string $operation) {
    $payment = Payment::factory()->create();

    match ($operation) {
        'update' => $payment->forceFill(['amount' => '1.00'])->save(),
        'delete' => $payment->delete(),
    };
})->with(['update', 'delete'])->throws(LockedDocumentException::class);

it('cancels a payment only once', function () {
    $payment = Payment::factory()->create();
    $payment->forceFill(['cancelled_at' => now(), 'cancellation_reason' => 'Saisie en double'])->save();

    $payment->forceFill(['cancelled_at' => now()->addDay(), 'cancellation_reason' => 'Autre'])->save();
})->throws(LockedDocumentException::class);

it('logs the number, status and total of the invoice', function () {
    $invoice = Invoice::factory()->create();
    $invoice->lines()->create(['description' => 'Conseil', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '1000']);

    $logged = Activity::query()->where('subject_type', $invoice->getMorphClass())->where('subject_id', $invoice->id)->latest('id')->first();

    expect($logged->attribute_changes->get('attributes'))->toBe(['total' => '1000.00']);
});
