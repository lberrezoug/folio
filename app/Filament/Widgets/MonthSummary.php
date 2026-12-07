<?php

namespace App\Filament\Widgets;

use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Support\DashboardMetrics;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Current month at a glance. Quote figures are commercial data, hidden from the accountant.
 */
class MonthSummary extends Widget
{
    protected static ?int $sort = 1;

    protected string $view = 'filament.widgets.month-summary';

    /**
     * Shown to whoever sees collections or quotes; each figure is filtered below.
     */
    public static function canView(): bool
    {
        return Gate::allows('viewAny', Invoice::class) || Gate::allows('viewAny', SalesDocument::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $metrics = app(DashboardMetrics::class);
        $today = CarbonImmutable::today();
        $kpis = [];

        if (Gate::allows('viewAny', Invoice::class)) {
            $payments = $metrics->monthPaymentCount($today);
            $overdue = $metrics->overdue($today);

            array_push($kpis,
                [
                    'label' => __('dashboard.month.collected'),
                    'value' => Money::format($metrics->monthCollected($today), 0),
                    'note' => trans_choice('dashboard.month.payments', $payments),
                    'tone' => null,
                ],
                [
                    'label' => __('dashboard.month.overdue_invoices'),
                    'value' => (string) $overdue['count'],
                    'note' => $overdue['count'] > 0 ? __('dashboard.month.to_collect', ['amount' => Money::format($overdue['amount'], 0)]) : __('dashboard.month.none'),
                    'tone' => $overdue['count'] > 0 ? 'danger' : 'success',
                ]
            );
        }

        if (Gate::allows('viewAny', SalesDocument::class)) {
            $quotes = $metrics->pendingQuotes();
            $conversion = $metrics->conversion($today);

            $kpis[] = [
                'label' => __('dashboard.month.pending_quotes'),
                'value' => (string) $quotes['count'],
                'note' => $quotes['count'] > 0 ? Money::format($quotes['amount'], 0) : __('dashboard.month.no_pending_quotes'),
                'tone' => null,
            ];
            $kpis[] = [
                'label' => __('dashboard.month.signature_rate'),
                'value' => $conversion['rate'] === null ? '—' : str_replace('.', ',', (string) $conversion['rate']).' %',
                'note' => __('dashboard.month.signed_of_sent', ['accepted' => $conversion['accepted'], 'sent' => $conversion['sent'], 'year' => $today->year]),
                'tone' => null,
                // Drawn as a ring gauge.
                'ring' => $conversion['rate'] === null ? null : (float) (string) $conversion['rate'],
                'ring_caption' => __('dashboard.month.ring_caption', ['accepted' => $conversion['accepted'], 'sent' => $conversion['sent']]),
            ];
        }

        return [
            'month' => Str::ucfirst($today->locale(app()->getLocale())->translatedFormat('F Y')),
            'kpis' => $kpis,
        ];
    }
}
