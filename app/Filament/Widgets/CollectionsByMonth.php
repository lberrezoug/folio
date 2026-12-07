<?php

namespace App\Filament\Widgets;

use App\Models\Invoice;
use App\Support\Money;
use App\Support\RevenueLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Gate;

/**
 * Collected revenue per month of the current year (payment date), drawn as bars.
 * Same source as the revenue book.
 */
class CollectionsByMonth extends Widget
{
    protected static ?int $sort = 3;

    /**
     * Collected revenue is accounting data: only for the roles with access to accounting.
     */
    public static function canView(): bool
    {
        return Gate::allows('viewAny', Invoice::class);
    }

    protected string $view = 'filament.widgets.collections-by-month';

    private const INITIALS = ['J', 'F', 'M', 'A', 'M', 'J', 'J', 'A', 'S', 'O', 'N', 'D'];

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $today = CarbonImmutable::today();
        $months = app(RevenueLedger::class)->forYear($today->year)['months'];
        $max = array_reduce(
            $months,
            fn (BigDecimal $carry, array $month): BigDecimal => BigDecimal::max($carry, $month['collected']),
            BigDecimal::zero(),
        );

        $bars = array_map(fn (array $month): array => [
            'initial' => self::INITIALS[$month['month'] - 1],
            'name' => $month['label'],
            'amount' => Money::format($month['collected'], 0),
            // Thousands of DA above the bar, empty for a month without payment.
            'short' => $month['collected']->isPositive()
                ? Money::number($month['collected']->dividedBy(1000, 0, RoundingMode::HalfUp), 0)
                : '',
            'height' => $max->isZero() ? '0' : (string) $month['collected']->multipliedBy(100)->dividedBy($max, 1, RoundingMode::Down),
            'current' => $month['month'] === $today->month,
            'future' => $month['month'] > $today->month,
        ], $months);

        $peak = null;

        foreach ($months as $month) {
            if ($month['collected']->isPositive() && ($peak === null || $month['collected']->isGreaterThan($peak['collected']))) {
                $peak = $month;
            }
        }

        return [
            'year' => $today->year,
            'bars' => $bars,
            'total' => Money::format(end($months)['cumulative'], 0),
            'peak' => $peak === null ? null : $peak['label'],
        ];
    }
}
