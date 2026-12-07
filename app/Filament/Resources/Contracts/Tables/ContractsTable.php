<?php

namespace App\Filament\Resources\Contracts\Tables;

use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Models\Contract;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContractsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->emptyStateHeading(__('contracts.table.empty_heading'))
            ->emptyStateDescription(__('contracts.table.empty_description'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('company'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('contracts.fields.number'))->placeholder(__('contracts.fields.draft'))->searchable()->sortable(),
                TextColumn::make('type')->label(__('contracts.fields.type'))->badge(),
                TextColumn::make('company.legal_name')->label(__('contracts.fields.company'))->searchable()->sortable(),
                TextColumn::make('title')->label(__('contracts.fields.title'))->searchable()->limit(40),
                TextColumn::make('issued_on')->label(__('contracts.fields.issued_on'))->date()->sortable()->placeholder('—'),
                TextColumn::make('amount')->label(__('contracts.fields.amount'))->alignEnd()->sortable()->placeholder('—')
                    ->formatStateUsing(fn (Contract $record): string => $record->amount !== null ? Money::format($record->amount) : '—'),
                TextColumn::make('status')->label(__('contracts.fields.status'))->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('contracts.fields.status'))->options(ContractStatus::class),
                SelectFilter::make('type')->label(__('contracts.fields.type'))->options(ContractType::class),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
