<?php

namespace App\Filament\Resources\SalesDocuments\Tables;

use App\Enums\SalesDocumentStatus;
use App\Models\SalesDocument;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SalesDocumentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->emptyStateHeading(__('sales.table.empty_heading'))
            ->emptyStateDescription(__('sales.table.empty_description'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('company'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('sales.fields.number'))->placeholder(__('sales.draft'))->searchable()->sortable(),
                TextColumn::make('company.legal_name')->label(__('sales.fields.company'))->searchable()->sortable(),
                TextColumn::make('subject')->label(__('sales.fields.subject'))->searchable()->limit(50)
                    ->description(fn (SalesDocument $record): ?string => $record->api_token_name === null ? null : __('api.origin.by', ['name' => $record->api_token_name])),
                TextColumn::make('issued_on')->label(__('sales.fields.date'))->date()->sortable()->placeholder('—'),
                TextColumn::make('valid_until')->label(__('sales.fields.valid_until'))->date()->sortable()->placeholder('—'),
                TextColumn::make('total')->label(__('sales.fields.total'))->alignEnd()->sortable()
                    ->formatStateUsing(fn (SalesDocument $record): string => Money::format($record->total)),
                TextColumn::make('status')->label(__('sales.fields.status'))->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('sales.fields.status'))->options(SalesDocumentStatus::class),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
