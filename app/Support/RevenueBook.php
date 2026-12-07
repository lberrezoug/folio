<?php

namespace App\Support;

use App\Models\Payment;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Revenue book: one receipt per row, at the payment date. Same
 * criterion as RevenueLedger (non-cancelled payments), hence the same total.
 */
final class RevenueBook
{
    /**
     * @return array{rows: list<array{date: string, invoice: string, client: string, method: string, reference: string, amount: BigDecimal}>, total: BigDecimal}
     */
    public function forPeriod(int $year, ?int $month = null): array
    {
        $from = CarbonImmutable::create($year, $month ?? 1, 1);
        $to = $month === null ? $from->endOfYear() : $from->endOfMonth();

        $payments = Payment::query()
            ->active()
            ->with('invoice.company')
            ->whereDate('paid_on', '>=', $from->toDateString())
            ->whereDate('paid_on', '<=', $to->toDateString())
            ->orderBy('paid_on')
            ->orderBy('id')
            ->get();

        return [
            'rows' => $payments->map(fn (Payment $payment): array => [
                'date' => $payment->paid_on->format('d/m/Y'),
                'invoice' => (string) $payment->invoice->number,
                'client' => $payment->invoice->company->legal_name,
                'method' => $payment->method->getLabel(),
                'reference' => (string) $payment->reference,
                'amount' => $payment->amount,
            ])->all(),
            'total' => $payments->reduce(
                fn (BigDecimal $sum, Payment $payment): BigDecimal => $sum->plus($payment->amount),
                BigDecimal::zero(),
            )->toScale(2),
        ];
    }
}
