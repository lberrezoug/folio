<?php

namespace App\Filament\Resources\Documents\Tables;

use App\Enums\DocumentStatus;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DocumentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->emptyStateHeading(__('documents.table.empty_heading'))
            ->emptyStateDescription(__('documents.table.empty_description'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['company', 'quote'])->withCount('versions'))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->label(__('documents.fields.title_short'))->searchable()->limit(50),
                TextColumn::make('company.legal_name')->label(__('documents.fields.company'))->searchable()->sortable(),
                TextColumn::make('quote.number')->label(__('documents.fields.quote'))->placeholder(__('documents.fields.draft')),
                TextColumn::make('status')->label(__('documents.fields.status'))->badge(),
                TextColumn::make('versions_count')->label(__('documents.fields.versions'))->alignEnd(),
                TextColumn::make('updated_at')->label(__('documents.fields.modified_on'))->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('documents.fields.status'))->options(DocumentStatus::class),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
