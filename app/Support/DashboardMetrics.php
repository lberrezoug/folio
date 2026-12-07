<?php

namespace App\Support;

use App\Enums\CeilingLevel;
use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\PipelineStage;
use App\Models\SalesDocument;
use App\Settings\TaxSettings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Dashboard indicators. Revenue comes only from RevenueLedger, like
 * the revenue book: the two screens cannot diverge.
 */
final class DashboardMetrics
{
    public const WARNING_PERCENT = 80;

    public const DANGER_PERCENT = 95;

    public function __construct(
        private readonly RevenueLedger $ledger,
        private readonly TaxSettings $tax,
    ) {}

    public function monthCollected(CarbonImmutable $today): BigDecimal
    {
        return $this->ledger->forYear($today->year)['months'][$today->month - 1]['collected'];
    }

    public function yearCollected(CarbonImmutable $today): BigDecimal
    {
        return $this->ledger->forYear($today->year)['total'];
    }

    public function ifuDue(CarbonImmutable $today): BigDecimal
    {
        return $this->ledger->forYear($today->year)['ifuDue'];
    }

    /**
     * @return array{percent: BigDecimal, remaining: BigDecimal, level: CeilingLevel}
     */
    public function ceiling(CarbonImmutable $today): array
    {
        $year = $this->ledger->forYear($today->year);
        $total = $year['total'];
        $ceiling = $this->tax->annualRevenueCeiling();
        $scaled = $total->multipliedBy(100);
        $level = $this->levelFor($total);

        return [
            // Truncated: 79.96% must not display as "80%" until the alert is active.
            'percent' => $ceiling->isZero()
                ? BigDecimal::zero()->toScale(1)
                : $scaled->dividedBy($ceiling, 1, RoundingMode::Down),
            'remaining' => $year['remaining'],
            'level' => $level,
        ];
    }

    /**
     * Alert level of an amount against the annual ceiling (80 % and 95 % thresholds).
     */
    public function levelFor(BigDecimal $amount): CeilingLevel
    {
        $ceiling = $this->tax->annualRevenueCeiling();
        $scaled = $amount->multipliedBy(100);

        return match (true) {
            $ceiling->isZero() => CeilingLevel::Ok,
            $amount->isGreaterThan($ceiling) => CeilingLevel::Exceeded,
            $scaled->isGreaterThanOrEqualTo($ceiling->multipliedBy(self::DANGER_PERCENT)) => CeilingLevel::Danger,
            $scaled->isGreaterThanOrEqualTo($ceiling->multipliedBy(self::WARNING_PERCENT)) => CeilingLevel::Warning,
            default => CeilingLevel::Ok,
        };
    }

    /**
     * Sum of the weighted amounts of opportunities neither won nor lost.
     */
    public function weightedPipeline(): BigDecimal
    {
        return Opportunity::query()
            ->whereNotNull('estimated_amount')
            ->whereHas('stage', fn ($stage) => $stage->where('is_won', false)->where('is_lost', false))
            ->get()
            ->reduce(
                fn (BigDecimal $sum, Opportunity $opportunity): BigDecimal => $sum->plus($opportunity->weightedAmount() ?? BigDecimal::zero()),
                BigDecimal::zero(),
            )
            ->toScale(2);
    }

    /**
     * Issued invoices whose due date has passed and whose remaining amount is positive.
     * The stored status is not used: the nightly command may not have run.
     *
     * @return array{count: int, amount: BigDecimal}
     */
    public function overdue(CarbonImmutable $today): array
    {
        $invoices = Invoice::query()->overdueOn($today)->get()
            ->filter(fn (Invoice $invoice): bool => $invoice->remaining()->isPositive());

        return [
            'count' => $invoices->count(),
            'amount' => $invoices->reduce(
                fn (BigDecimal $sum, Invoice $invoice): BigDecimal => $sum->plus($invoice->remaining()),
                BigDecimal::zero(),
            )->toScale(2),
        ];
    }

    /**
     * @return array{rate: ?BigDecimal, accepted: int, sent: int}
     */
    public function conversion(CarbonImmutable $today): array
    {
        $quotes = SalesDocument::query()
            ->ofType(SalesDocumentType::Quote)
            ->whereDate('issued_on', '>=', $today->startOfYear()->toDateString())
            ->whereDate('issued_on', '<=', $today->endOfYear()->toDateString());

        $sent = (clone $quotes)->whereIn('status', [
            SalesDocumentStatus::Sent->value,
            SalesDocumentStatus::Accepted->value,
            SalesDocumentStatus::Refused->value,
            SalesDocumentStatus::Expired->value,
        ])->count();
        $accepted = (clone $quotes)->where('status', SalesDocumentStatus::Accepted->value)->count();

        return [
            'rate' => $sent === 0
                ? null
                : BigDecimal::of($accepted)->multipliedBy(100)->dividedBy($sent, 1, RoundingMode::HalfUp),
            'accepted' => $accepted,
            'sent' => $sent,
        ];
    }

    /**
     * Linear projection of the year's collected revenue at December 31st, from the
     * pace so far. Null before any payment of the year: no pace to extrapolate.
     */
    public function projection(CarbonImmutable $today): ?BigDecimal
    {
        $total = $this->yearCollected($today);

        if (! $total->isPositive()) {
            return null;
        }

        return $total
            ->multipliedBy($today->daysInYear)
            ->dividedBy($today->dayOfYear, 0, RoundingMode::HalfUp)
            ->toScale(2);
    }

    /**
     * Number of active payments received in the current month.
     */
    public function monthPaymentCount(CarbonImmutable $today): int
    {
        return Payment::query()
            ->active()
            ->whereDate('paid_on', '>=', $today->startOfMonth()->toDateString())
            ->whereDate('paid_on', '<=', $today->endOfMonth()->toDateString())
            ->count();
    }

    /**
     * Quotes sent and still awaiting an answer.
     *
     * @return array{count: int, amount: BigDecimal}
     */
    public function pendingQuotes(): array
    {
        $quotes = SalesDocument::query()
            ->ofType(SalesDocumentType::Quote)
            ->where('status', SalesDocumentStatus::Sent->value)
            ->get(['id', 'total']);

        return [
            'count' => $quotes->count(),
            'amount' => $quotes->reduce(
                fn (BigDecimal $sum, SalesDocument $quote): BigDecimal => $sum->plus($quote->total),
                BigDecimal::zero(),
            )->toScale(2),
        ];
    }

    /**
     * Open stages (neither won nor lost) in pipeline order, with their opportunities
     * count and estimated amount (not weighted).
     *
     * @return list<array{name: string, count: int, amount: BigDecimal}>
     */
    public function pipelineByStage(): array
    {
        $stages = PipelineStage::query()
            ->ordered()
            ->where('is_won', false)
            ->where('is_lost', false)
            ->get(['id', 'name']);

        // One query for all open stages, summed with brick/math.
        $byStage = Opportunity::query()
            ->whereIn('pipeline_stage_id', $stages->pluck('id'))
            ->get(['id', 'pipeline_stage_id', 'estimated_amount'])
            ->groupBy('pipeline_stage_id');

        return $stages
            ->map(function (PipelineStage $stage) use ($byStage): array {
                $opportunities = $byStage->get($stage->id, collect());

                return [
                    'name' => $stage->name,
                    'count' => $opportunities->count(),
                    'amount' => $opportunities->reduce(
                        fn (BigDecimal $sum, Opportunity $opportunity): BigDecimal => $sum->plus($opportunity->estimated_amount ?? BigDecimal::zero()),
                        BigDecimal::zero(),
                    )->toScale(2),
                ];
            })
            ->values()
            ->all();
    }
}
