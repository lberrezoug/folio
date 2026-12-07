<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\PipelineBoard;
use App\Models\Opportunity;
use App\Support\DashboardMetrics;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Gate;

/**
 * Open pipeline stages with their count and estimated amount. Commercial data,
 * hidden from the accountant.
 */
class PipelineByStage extends Widget
{
    protected static ?int $sort = 4;

    protected string $view = 'filament.widgets.pipeline-by-stage';

    public static function canView(): bool
    {
        return Gate::allows('viewAny', Opportunity::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $metrics = app(DashboardMetrics::class);
        $stages = $metrics->pipelineByStage();
        $max = array_reduce(
            $stages,
            fn (BigDecimal $carry, array $stage): BigDecimal => BigDecimal::max($carry, $stage['amount']),
            BigDecimal::zero(),
        );

        $open = array_reduce($stages, fn (BigDecimal $sum, array $stage): BigDecimal => $sum->plus($stage['amount']), BigDecimal::zero());
        $weighted = $metrics->weightedPipeline();

        return [
            'weighted' => Money::format($weighted, 0),
            // Ring gauge: weighted forecast as a share of the open amount (average chance of winning).
            'chance' => $open->isPositive() ? (int) (string) $weighted->multipliedBy(100)->dividedBy($open, 0, RoundingMode::HalfUp) : null,
            'open' => Money::format($open, 0),
            'boardUrl' => PipelineBoard::getUrl(),
            'stages' => array_map(fn (array $stage): array => [
                'name' => $stage['name'],
                'count' => $stage['count'],
                'amount' => Money::format($stage['amount'], 0),
                'width' => $max->isZero() ? '0' : (string) $stage['amount']->multipliedBy(100)->dividedBy($max, 1, RoundingMode::Down),
            ], $stages),
        ];
    }
}
