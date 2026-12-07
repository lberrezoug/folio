<?php

use App\Models\Invoice;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 10:00', 'Africa/Algiers'));
});

it('excludes from overdue the invoice fully covered by a credit note', function () {
    // Issued on 2026-06-01, due on 2026-06-11.
    $covered = Invoice::factory()->issued()->create(['total' => '1000.00', 'payment_term_days' => 10]);
    $covered->forceFill(['credited_total' => '1000.00'])->save();
    $open = Invoice::factory()->issued()->create(['total' => '1000.00', 'payment_term_days' => 10]);

    $ids = Invoice::query()->overdueOn(CarbonImmutable::parse('2026-06-20'))->pluck('id')->all();

    expect($ids)->toBe([$open->id]);
});

it('keeps the invoice whose credit note only covers part of it', function () {
    $partial = Invoice::factory()->issued()->create(['total' => '1000.00', 'payment_term_days' => 10]);
    $partial->forceFill(['credited_total' => '400.00', 'paid_total' => '100.00'])->save();

    expect(Invoice::query()->overdueOn(CarbonImmutable::parse('2026-06-20'))->pluck('id')->all())->toBe([$partial->id]);
});
