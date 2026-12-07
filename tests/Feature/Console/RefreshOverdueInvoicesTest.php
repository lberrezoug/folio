<?php

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

it('marks unpaid due invoices as "overdue"', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
    $issued = Invoice::factory()->issued()->create(['total' => '1000.00', 'payment_term_days' => 30]);
    $partial = Invoice::factory()->issued()->create(['total' => '1000.00', 'payment_term_days' => 30]);
    $partial->forceFill(['paid_total' => '400.00', 'status' => InvoiceStatus::PartiallyPaid])->save();
    $paid = Invoice::factory()->issued()->create(['total' => '1000.00', 'payment_term_days' => 30]);
    $paid->forceFill(['paid_total' => '1000.00', 'status' => InvoiceStatus::Paid])->save();
    $lastDay = Invoice::factory()->issued()->create(['total' => '1000.00', 'payment_term_days' => 31]);
    $draft = Invoice::factory()->create(['total' => '1000.00']);

    // Due date of July 15 passed on July 16 at 00:15, Algiers time.
    $this->travelTo(CarbonImmutable::parse('2026-07-16 00:15', 'Africa/Algiers'));

    $this->artisan('folio:refresh-overdue-invoices')
        ->expectsOutput('2 facture(s) en retard.')
        ->assertSuccessful();

    expect($issued->fresh()->status)->toBe(InvoiceStatus::Overdue)
        ->and($partial->fresh()->status)->toBe(InvoiceStatus::Overdue)
        ->and($paid->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($lastDay->fresh()->status)->toBe(InvoiceStatus::Issued)
        ->and($draft->fresh()->status)->toBe(InvoiceStatus::Draft);
});

it('schedules the overdue pass every night', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'folio:refresh-overdue-invoices'));

    expect($event?->expression)->toBe('15 0 * * *');
});
