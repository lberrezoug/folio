<?php

namespace App\Support;

use App\Enums\InvoiceStatus;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Carbon\CarbonImmutable;

/**
 * Status of an issued invoice, derived from its total, the non-cancelled payments,
 * the credit notes and the due date. Being overdue takes precedence over partial payment.
 */
final class InvoiceStatusResolver
{
    public static function resolve(
        BigNumber|string $total,
        BigNumber|string $paid,
        BigNumber|string $credited,
        CarbonImmutable $dueOn,
        CarbonImmutable $today,
    ): InvoiceStatus {
        $paid = BigDecimal::of($paid);
        $remaining = BigDecimal::of($total)->minus($paid)->minus($credited);

        if (! $remaining->isPositive()) {
            return $paid->isPositive() ? InvoiceStatus::Paid : InvoiceStatus::Cancelled;
        }

        if ($dueOn->startOfDay()->lessThan($today->startOfDay())) {
            return InvoiceStatus::Overdue;
        }

        return $paid->isPositive() ? InvoiceStatus::PartiallyPaid : InvoiceStatus::Issued;
    }
}
