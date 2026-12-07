<?php

namespace App\Filament\Resources\Companies\Tables;

use App\Enums\Area;
use App\Enums\CompanySource;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class CompaniesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->emptyStateHeading(__('companies.table.empty_heading'))
            ->emptyStateDescription(__('companies.table.empty_description'))
            ->defaultSort('legal_name')
            ->columns([
                TextColumn::make('legal_name')->label(__('companies.fields.legal_name'))->searchable()->sortable(),
                TextColumn::make('legal_form')->label(__('companies.table.legal_form')),
                TextColumn::make('contacts_count')->label(__('companies.table.contacts'))->counts('contacts'),
                IconColumn::make('proforma_required')->label(__('companies.table.proforma'))->boolean(),
                TextColumn::make('observed_payment_days')->visible(fn (): bool => auth()->user()?->canView(Area::Accounting) ?? false)->label(__('companies.fields.observed_days_short'))->suffix(' '.__('companies.units.days_short'))->placeholder('—')->sortable(),
                TextColumn::make('source')->label(__('companies.fields.origin'))->toggleable(),
                TextColumn::make('updated_at')->label(__('companies.table.updated_at'))->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('source')->label(__('companies.fields.origin'))->options(CompanySource::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
