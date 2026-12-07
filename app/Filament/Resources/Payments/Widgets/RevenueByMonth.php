<?php

namespace App\Filament\Resources\Payments\Widgets;

use App\Models\Payment;
use App\Settings\TaxSettings;
use App\Support\Money;
use App\Support\RevenueLedger;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;

/**
 * "Revenue tracking" table of the kit: revenue received per month, annual
 * total, IFU and remainder under the ceiling, for the chosen year.
 */
class RevenueByMonth extends Widget
{
    protected string $view = 'filament.widgets.revenue-by-month';

    protected int|string|array $columnSpan = 'full';

    public int $year;

    public function mount(): void
    {
        $this->year = CarbonImmutable::today()->year;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $ledger = app(RevenueLedger::class)->forYear($this->year);
        $rate = str_replace('.', ',', rtrim(rtrim(app(TaxSettings::class)->ifu_rate, '0'), '.'));

        return [
            'years' => $this->years(),
            'rate' => $rate,
            'rows' => array_map(fn (array $month): array => [
                'label' => $month['label'],
                'collected' => Money::number($month['collected']),
                'cumulative' => Money::number($month['cumulative']),
                'ifu' => Money::number($month['ifu']),
                'remaining' => Money::number($month['remaining']),
            ], $ledger['months']),
            'total' => Money::format($ledger['total']),
            'ifuDue' => Money::format($ledger['ifuDue']),
            'remaining' => Money::format($ledger['remaining']),
            'ceilingExceeded' => $ledger['ceilingExceeded'],
        ];
    }

    /**
     * Years offered: from the first year with receipts to the current year.
     *
     * @return list<int>
     */
    private function years(): array
    {
        $current = CarbonImmutable::today()->year;
        $first = Payment::query()->min('paid_on');
        $from = $first !== null ? min(CarbonImmutable::parse((string) $first)->year, $current) : $current;

        return range($current, min($from, $this->year));
    }
}
