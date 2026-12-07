<?php

namespace App\Support;

use App\Enums\InboundRequestStatus;
use App\Filament\Resources\DunningDrafts\DunningDraftResource;
use App\Filament\Resources\InboundRequests\InboundRequestResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Opportunities\OpportunityResource;
use App\Models\DunningDraft;
use App\Models\InboundRequest;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * Builds the dashboard "to do today" list from existing data: new inbound requests,
 * dunning drafts to review, opportunity actions due or late, overdue invoices without
 * a pending dunning draft, and upcoming fiscal deadlines. Each source is filtered by
 * the user's permissions, so the accountant only sees accounting items.
 */
final class DashboardTodo
{
    public const LIMIT = 8;

    private const PER_SOURCE = 20;

    public function __construct(private readonly FiscalCalendar $fiscal) {}

    /**
     * @return array{items: list<array{title: string, detail: string, badge: string, tone: string, icon: string, url: ?string}>, total: int}
     */
    public function for(User $user, CarbonImmutable $today): array
    {
        $items = [
            ...$this->inbound($user),
            ...$this->dunning($user),
            ...$this->actions($user, $today),
            ...$this->overdueInvoices($user, $today),
            ...$this->deadlines($user, $today),
        ];

        return ['items' => array_slice($items, 0, self::LIMIT), 'total' => count($items)];
    }

    /**
     * @return list<array{title: string, detail: string, badge: string, tone: string, icon: string, url: ?string}>
     */
    private function inbound(User $user): array
    {
        if (! Gate::forUser($user)->allows('viewAny', InboundRequest::class)) {
            return [];
        }

        $url = InboundRequestResource::getUrl('index');

        return InboundRequest::query()
            ->where('status', InboundRequestStatus::New->value)
            ->latest('received_at')
            ->limit(self::PER_SOURCE)
            ->get()
            ->map(fn (InboundRequest $request): array => [
                'title' => __('dashboard.todo.request_from', ['name' => $request->from_name ?: $request->from_email]),
                'detail' => $request->subject ?: ($request->company_name ?: __('dashboard.todo.received_on', ['date' => $request->received_at->format('d/m/Y')])),
                'badge' => __('dashboard.todo.badge_new'),
                'tone' => 'primary',
                'icon' => 'folio-inbox',
                'url' => $url,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{title: string, detail: string, badge: string, tone: string, icon: string, url: ?string}>
     */
    private function dunning(User $user): array
    {
        if (! Gate::forUser($user)->allows('viewAny', DunningDraft::class)) {
            return [];
        }

        $url = DunningDraftResource::getUrl('index');

        return DunningDraft::query()
            ->pending()
            ->with('invoice.company')
            ->orderBy('generated_on')
            ->limit(self::PER_SOURCE)
            ->get()
            ->map(fn (DunningDraft $draft): array => [
                'title' => __('dashboard.todo.dunning_to_approve', ['invoice' => $draft->invoice->number ?? __('dashboard.todo.invoice')]),
                'detail' => $draft->invoice->company->legal_name.', '.Money::format($draft->invoice->remaining(), 0),
                'badge' => __('dashboard.todo.badge_dunning'),
                'tone' => 'warning',
                'icon' => 'folio-bell',
                'url' => $url,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{title: string, detail: string, badge: string, tone: string, icon: string, url: ?string}>
     */
    private function actions(User $user, CarbonImmutable $today): array
    {
        if (! Gate::forUser($user)->allows('viewAny', Opportunity::class)) {
            return [];
        }

        return Opportunity::query()
            ->actionDue($today)
            ->with('company')
            ->orderBy('next_action_date')
            ->limit(self::PER_SOURCE)
            ->get()
            ->map(function (Opportunity $opportunity) use ($today, $user): array {
                $late = $opportunity->next_action_date?->isBefore($today) ?? false;
                $days = $late ? (int) $opportunity->next_action_date->diffInDays($today) : 0;

                return [
                    'title' => $opportunity->next_action ?: $opportunity->title,
                    'detail' => $opportunity->company->legal_name.', '.match (true) {
                        ! $late => __('dashboard.todo.planned_today'),
                        $days === 1 => __('dashboard.todo.planned_yesterday'),
                        default => __('dashboard.todo.planned_days_ago', ['days' => $days]),
                    },
                    'badge' => $late ? __('dashboard.todo.badge_late') : __('dashboard.todo.badge_today'),
                    'tone' => $late ? 'danger' : 'success',
                    'icon' => $late ? 'folio-clock' : 'folio-target',
                    'url' => Gate::forUser($user)->allows('update', $opportunity)
                        ? OpportunityResource::getUrl('edit', ['record' => $opportunity])
                        : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Overdue invoices that already have a dunning draft to review are listed once,
     * as the dunning item, unless the user cannot see dunning drafts.
     *
     * @return list<array{title: string, detail: string, badge: string, tone: string, icon: string, url: ?string}>
     */
    private function overdueInvoices(User $user, CarbonImmutable $today): array
    {
        if (! Gate::forUser($user)->allows('viewAny', Invoice::class)) {
            return [];
        }

        return Invoice::query()
            ->overdueOn($today)
            // Listed once, as the dunning item, for users who see dunning drafts.
            ->when(
                Gate::forUser($user)->allows('viewAny', DunningDraft::class),
                fn ($query) => $query->whereNotIn('id', DunningDraft::query()->pending()->select('invoice_id')),
            )
            ->with('company')
            ->orderBy('due_on')
            ->limit(self::PER_SOURCE)
            ->get()
            ->map(function (Invoice $invoice) use ($today): array {
                $days = (int) $invoice->due_on->diffInDays($today);

                return [
                    'title' => __('dashboard.todo.overdue_invoice', ['number' => $invoice->number]),
                    'detail' => $invoice->company->legal_name.', '.Money::format($invoice->remaining(), 0).', '.trans_choice('dashboard.todo.days_late', $days),
                    'badge' => __('dashboard.todo.badge_unpaid'),
                    'tone' => 'danger',
                    'icon' => 'folio-receipt',
                    'url' => InvoiceResource::getUrl('view', ['record' => $invoice]),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array{title: string, detail: string, badge: string, tone: string, icon: string, url: ?string}>
     */
    private function deadlines(User $user, CarbonImmutable $today): array
    {
        // Tax deadlines concern accounting: hidden from the roles without access to it.
        if (! Gate::forUser($user)->allows('viewAny', Invoice::class)) {
            return [];
        }

        return array_map(fn (array $deadline): array => [
            'title' => $deadline['label'],
            'detail' => __('dashboard.todo.tax_deadline', ['date' => $deadline['date']->format('d/m/Y')]),
            'badge' => match ($deadline['days_left']) {
                0 => __('dashboard.todo.badge_today'),
                1 => __('dashboard.todo.badge_tomorrow'),
                default => __('dashboard.todo.badge_in_days', ['days' => $deadline['days_left']]),
            },
            'tone' => 'gray',
            'icon' => 'folio-calendar',
            'url' => null,
        ], $this->fiscal->upcoming($today));
    }
}
