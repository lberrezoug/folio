<?php

namespace App\Filament\Resources\Contacts\Tables;

use App\Models\Contact;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * E-mail and phone are encrypted: displayed, but neither sortable nor searchable.
 */
class ContactsTable
{
    public static function configure(Table $table, bool $withCompany = true): Table
    {
        return $table
            ->emptyStateHeading(__('contacts.table.empty_heading'))
            ->emptyStateDescription(__('contacts.table.empty_description'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('company'))
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('last_name')->label(__('contacts.fields.last_name'))
                    ->formatStateUsing(fn ($record): string => $record->full_name)
                    ->searchable(['first_name', 'last_name'])->sortable()
                    ->description(fn (Contact $record): ?string => $record->api_token_name === null ? null : __('api.origin.by', ['name' => $record->api_token_name])),
                TextColumn::make('company.legal_name')->label(__('contacts.fields.company'))
                    ->searchable()->sortable()->visible($withCompany),
                TextColumn::make('job_title')->label(__('contacts.fields.job_title'))->placeholder('—'),
                TextColumn::make('email')->label(__('contacts.fields.email'))->placeholder('—')->copyable(),
                TextColumn::make('phone')->label(__('contacts.fields.phone'))->placeholder('—'),
                IconColumn::make('is_signatory')->label(__('contacts.table.is_signatory'))->boolean(),
                IconColumn::make('is_billing_contact')->label(__('contacts.table.is_billing_contact'))->boolean(),
                TextColumn::make('retention')->label(__('contacts.table.retention'))->badge()
                    ->state(fn (Contact $record): ?string => match (true) {
                        $record->isAnonymized() => __('contacts.retention.anonymized'),
                        $record->retention_flagged_at !== null => __('contacts.retention.to_anonymize'),
                        default => null,
                    })
                    ->color(fn (?string $state): string => $state === __('contacts.retention.to_anonymize') ? 'warning' : 'gray')
                    ->tooltip(fn (Contact $record): ?string => $record->retention_flagged_at !== null && ! $record->isAnonymized()
                        ? __('contacts.retention.flagged_tooltip', ['date' => $record->retention_flagged_at->format('d/m/Y')])
                        : null)
                    ->placeholder('—'),
            ])
            ->filters([
                TrashedFilter::make(),
                Filter::make('retention_flagged')->label(__('contacts.retention.to_anonymize'))->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('retention_flagged_at')->whereNull('anonymized_at')),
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
