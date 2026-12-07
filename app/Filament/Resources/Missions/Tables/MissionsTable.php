<?php

namespace App\Filament\Resources\Missions\Tables;

use App\Enums\MissionStatus;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Mission list, filterable by status and by start period: the planning view.
 */
class MissionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('company'))
            ->defaultSort('starts_on', 'desc')
            ->emptyStateHeading(__('missions.table.empty_heading'))
            ->emptyStateDescription(__('missions.table.empty_description'))
            ->columns([
                TextColumn::make('title')->label(__('missions.fields.title'))->searchable()->limit(50),
                TextColumn::make('company.legal_name')->label(__('missions.fields.company'))->searchable()->sortable(),
                TextColumn::make('status')->label(__('missions.fields.status'))->badge(),
                TextColumn::make('starts_on')->label(__('missions.fields.starts_on'))->date('d/m/Y')->sortable()->placeholder('—'),
                TextColumn::make('planned_end_on')->label(__('missions.fields.planned_end_on'))->date('d/m/Y')->sortable()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('missions.fields.status'))->options(MissionStatus::class),
                Filter::make('periode')
                    ->label(__('missions.fields.period'))
                    ->schema([
                        DatePicker::make('from')->label(__('missions.fields.from')),
                        DatePicker::make('until')->label(__('missions.fields.until')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(filled($data['from'] ?? null), fn (Builder $q): Builder => $q->whereDate('starts_on', '>=', $data['from']))
                        ->when(filled($data['until'] ?? null), fn (Builder $q): Builder => $q->whereDate('starts_on', '<=', $data['until']))),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
