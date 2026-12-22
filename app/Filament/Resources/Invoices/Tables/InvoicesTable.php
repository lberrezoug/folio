<?php

namespace App\Filament\Resources\Invoices\Tables;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Invoice;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InvoicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->emptyStateHeading(__('invoices.table.empty_heading'))
            ->emptyStateDescription(__('invoices.table.empty_description'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('company'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('sales.fields.number'))->placeholder(__('sales.draft'))->searchable()->sortable(),
                TextColumn::make('company.legal_name')->label(__('sales.fields.company'))->searchable()->sortable()
                    ->description(fn (Invoice $record): ?string => $record->api_token_name === null ? null : __('api.origin.by', ['name' => $record->api_token_name])),
                TextColumn::make('type')->label(__('invoices.fields.type'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('subject')->label(__('sales.fields.subject'))->searchable()->limit(40)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('issued_on')->label(__('sales.fields.date'))->date()->sortable()->placeholder('—'),
                TextColumn::make('due_on')->label(__('invoices.fields.due_on'))->date()->sortable()->placeholder('—'),
                TextColumn::make('total')->label(__('sales.fields.total'))->alignEnd()->sortable()
                    ->formatStateUsing(fn (Invoice $record): string => Money::format($record->total)),
                TextColumn::make('remaining')->label(__('invoices.fields.remaining'))->alignEnd()
                    ->state(fn (Invoice $record): string => Money::format($record->remaining())),
                TextColumn::make('status')->label(__('sales.fields.status'))->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('sales.fields.status'))->options(InvoiceStatus::class),
                SelectFilter::make('type')->label(__('invoices.fields.type'))->options(InvoiceType::class),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
