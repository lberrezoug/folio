<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Support\DashboardTodo;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

/**
 * Single "to do today" list (inbound requests, dunning drafts, opportunity actions,
 * overdue invoices, fiscal deadlines), filtered by the user's permissions.
 */
class TodoToday extends Widget
{
    protected static ?int $sort = 2;

    protected string $view = 'filament.widgets.todo-today';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = Auth::user();

        return $user instanceof User
            ? app(DashboardTodo::class)->for($user, CarbonImmutable::today())
            : ['items' => [], 'total' => 0];
    }
}
