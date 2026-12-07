<?php

namespace App\Filament\Resources\Opportunities\Tables;

use App\Models\Opportunity;
use App\Support\Money;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Support\Colors\Color;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OpportunitiesTable
{
    public static function configure(Table $table, bool $withCompany = true): Table
    {
        return $table
            ->emptyStateHeading(__('opportunities.table.empty_heading'))
            ->emptyStateDescription(__('opportunities.table.empty_description'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['company', 'stage']))
            ->defaultSort('next_action_date')
            ->columns([
                TextColumn::make('title')->label(__('opportunities.fields.title'))->searchable()->sortable()->wrap(),
                TextColumn::make('company.legal_name')->label(__('opportunities.fields.company'))
                    ->searchable()->sortable()->visible($withCompany),
                TextColumn::make('stage.name')->label(__('opportunities.fields.stage'))->badge()
                    ->color(fn (Opportunity $record): array => Color::hex($record->stage->color)),
                TextColumn::make('estimated_amount')->label(__('opportunities.fields.estimated_amount'))
                    ->formatStateUsing(fn (Opportunity $record): string => Money::format($record->estimated_amount))
                    ->alignEnd()->sortable(),
                TextColumn::make('probability')->label(__('opportunities.table.probability'))->suffix(' %')->alignEnd()->sortable(),
                TextColumn::make('next_action')->label(__('opportunities.table.next_action'))->placeholder('—')->limit(40),
                TextColumn::make('next_action_date')->label(__('opportunities.table.next_action_date'))->date()->sortable()->placeholder('—')
                    ->color(fn (Opportunity $record): ?string => $record->next_action_date?->isPast() && ! $record->next_action_date->isToday() ? 'danger' : null),
            ])
            ->filters([
                SelectFilter::make('pipeline_stage_id')->label(__('opportunities.fields.stage'))
                    ->relationship('stage', 'name', fn (Builder $query) => $query->orderBy('sort_order')),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
