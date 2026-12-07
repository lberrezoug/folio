<?php

namespace App\Support;

use App\Models\Payment;
use App\Settings\TaxSettings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Revenue tracking of the commercial kit: revenue collected per month (payment
 * date, non-cancelled payments), annual cumulative total, IFU and amount left under the ceiling.
 * Grouping in PHP: no date function specific to an SQL engine.
 */
final class RevenueLedger
{
    public function __construct(private readonly TaxSettings $tax) {}

    /**
     * @return array{
     *     months: list<array{month: int, label: string, collected: BigDecimal, cumulative: BigDecimal, ifu: BigDecimal, remaining: BigDecimal}>,
     *     total: BigDecimal,
     *     ifuDue: BigDecimal,
     *     remaining: BigDecimal,
     *     ceilingExceeded: bool,
     * }
     */
    public function forYear(int $year): array
    {
        $collected = array_fill(1, 12, BigDecimal::zero()->toScale(2));

        Payment::query()
            ->active()
            ->whereDate('paid_on', '>=', CarbonImmutable::create($year, 1, 1)->toDateString())
            ->whereDate('paid_on', '<=', CarbonImmutable::create($year, 12, 31)->toDateString())
            ->get(['paid_on', 'amount'])
            ->each(function (Payment $payment) use (&$collected): void {
                $month = $payment->paid_on->month;
                $collected[$month] = $collected[$month]->plus($payment->amount);
            });

        $ceiling = $this->tax->annualRevenueCeiling();
        $cumulative = BigDecimal::zero()->toScale(2);
        $months = [];

        foreach ($collected as $month => $amount) {
            $cumulative = $cumulative->plus($amount);
            $months[] = [
                'month' => $month,
                'label' => __('revenue_book.months.'.$month),
                'collected' => $amount,
                'cumulative' => $cumulative,
                'ifu' => $this->ifu($amount),
                'remaining' => $ceiling->minus($cumulative)->toScale(2),
            ];
        }

        $ifu = $this->ifu($cumulative);
        $minimum = $this->tax->ifuMinimum()->toScale(2);

        return [
            'months' => $months,
            'total' => $cumulative,
            'ifuDue' => $ifu->isLessThan($minimum) ? $minimum : $ifu,
            'remaining' => $ceiling->minus($cumulative)->toScale(2),
            'ceilingExceeded' => $cumulative->isGreaterThan($ceiling),
        ];
    }

    private function ifu(BigDecimal $amount): BigDecimal
    {
        return $amount->multipliedBy($this->tax->ifuRate())->dividedBy(100, 2, RoundingMode::HalfUp);
    }
}
