<?php

namespace App\Filament\Widgets;

use App\Enums\CeilingLevel;
use App\Models\Invoice;
use App\Settings\TaxSettings;
use App\Support\DashboardMetrics;
use App\Support\Money;
use App\Support\RevenueLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Gate;

/**
 * Year's collected revenue against the annual ceiling, with the 80 % and 95 %
 * thresholds, the linear projection at December 31st and the estimated IFU.
 * Read only, visible to the accountant.
 */
class CeilingGauge extends Widget
{
    protected static ?int $sort = 0;

    /**
     * Collected revenue is accounting data: only for the roles with access to accounting.
     */
    public static function canView(): bool
    {
        return Gate::allows('viewAny', Invoice::class);
    }

    protected int|string|array $columnSpan = ['default' => 1, 'lg' => 2, 'xl' => 2];

    protected string $view = 'filament.widgets.ceiling-gauge';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $metrics = app(DashboardMetrics::class);
        $tax = app(TaxSettings::class);
        $today = CarbonImmutable::today();
        $ceiling = $tax->annualRevenueCeiling();
        $total = $metrics->yearCollected($today);
        $state = $metrics->ceiling($today);
        $projection = $metrics->projection($today);
        $ifu = $metrics->ifuDue($today);

        return [
            'year' => $today->year,
            'total' => Money::number($total, 0),
            'trend' => $this->trend($total, $today),
            'percent' => str_replace('.', ',', (string) $state['percent']->toScale(0, RoundingMode::Down)),
            'ceiling' => Money::format($ceiling, 0),
            'warningAmount' => Money::number($ceiling->multipliedBy(DashboardMetrics::WARNING_PERCENT)->dividedBy(100, 0, RoundingMode::Down), 0),
            'dangerAmount' => Money::number($ceiling->multipliedBy(DashboardMetrics::DANGER_PERCENT)->dividedBy(100, 0, RoundingMode::Down), 0),
            'remaining' => Money::format($state['remaining'], 0),
            'level' => $state['level'],
            'exceeded' => $state['level'] === CeilingLevel::Exceeded,
            'ifu' => Money::format($ifu, 0),
            'ifuIsMinimum' => $ifu->isEqualTo($tax->ifuMinimum()),
            'projection' => $projection === null ? null : Money::format($this->roundThousands($projection), 0),
            'projectionLevel' => $projection === null ? null : $metrics->levelFor($projection),
            'fillWidth' => $this->width($total, $ceiling),
            'projectionWidth' => $projection === null ? '0' : $this->width($projection, $ceiling),
            'warningPercent' => DashboardMetrics::WARNING_PERCENT,
            'dangerPercent' => DashboardMetrics::DANGER_PERCENT,
        ];
    }

    /**
     * CSS width (percent of the ceiling, capped at 100) for display only.
     */
    private function width(BigDecimal $amount, BigDecimal $ceiling): string
    {
        if ($ceiling->isZero()) {
            return '0';
        }

        $percent = $amount->multipliedBy(100)->dividedBy($ceiling, 1, RoundingMode::Down);

        return (string) BigDecimal::min($percent, BigDecimal::of(100));
    }

    /**
     * Change against the same months of the previous year, in percent (null without a base).
     */
    private function trend(BigDecimal $total, CarbonImmutable $today): ?int
    {
        $previous = app(RevenueLedger::class)->forYear($today->year - 1)['months'][$today->month - 1]['cumulative'];

        if (! $previous->isPositive()) {
            return null;
        }

        return (int) (string) $total->minus($previous)->multipliedBy(100)->dividedBy($previous, 0, RoundingMode::HalfUp);
    }

    private function roundThousands(BigDecimal $amount): BigDecimal
    {
        return $amount->dividedBy(1000, 0, RoundingMode::HalfUp)->multipliedBy(1000);
    }
}
