<?php

use App\Enums\InvoiceStatus;
use App\Support\InvoiceStatusResolver;
use Carbon\CarbonImmutable;

it('derives the status of an issued invoice', function (string $paid, string $credited, string $dueOn, InvoiceStatus $expected) {
    $status = InvoiceStatusResolver::resolve(
        total: '1000.00',
        paid: $paid,
        credited: $credited,
        dueOn: CarbonImmutable::parse($dueOn),
        today: CarbonImmutable::parse('2026-06-15'),
    );

    expect($status)->toBe($expected);
})->with([
    'nothing paid, not yet due' => ['0.00', '0.00', '2026-06-30', InvoiceStatus::Issued],
    'échéance aujourd\'hui : pas encore en retard' => ['0.00', '0.00', '2026-06-15', InvoiceStatus::Issued],
    'partial payment, not yet due' => ['400.00', '0.00', '2026-06-30', InvoiceStatus::PartiallyPaid],
    'paid' => ['1000.00', '0.00', '2026-06-30', InvoiceStatus::Paid],
    'payée après l\'échéance' => ['1000.00', '0.00', '2026-06-01', InvoiceStatus::Paid],
    'overdue, nothing paid' => ['0.00', '0.00', '2026-06-14', InvoiceStatus::Overdue],
    'overdue, partial payment' => ['400.00', '0.00', '2026-06-14', InvoiceStatus::Overdue],
    'settled by payment and credit note' => ['600.00', '400.00', '2026-06-14', InvoiceStatus::Paid],
    'fully cancelled by credit note' => ['0.00', '1000.00', '2026-06-14', InvoiceStatus::Cancelled],
    'partial credit note, overdue' => ['0.00', '300.00', '2026-06-14', InvoiceStatus::Overdue],
    'partial credit note, not yet due' => ['0.00', '300.00', '2026-06-30', InvoiceStatus::Issued],
]);
