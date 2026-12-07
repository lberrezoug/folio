<?php

namespace App\Filament\Resources\Templates\Tables;

use App\Enums\TemplateType;
use App\Filament\Resources\Templates\Actions;
use App\Support\Activities\ActivityCatalog;
use App\Support\Locales;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TemplatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->emptyStateHeading(__('templates.table.empty_heading'))
            ->emptyStateDescription(__('templates.table.empty_description'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('templates.fields.name'))->searchable()->sortable(),
                TextColumn::make('key')->label(__('templates.fields.key'))->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('type')->label(__('templates.fields.type'))->badge(),
                TextColumn::make('locale')->label(__('templates.fields.locale'))->badge()->color('gray')
                    ->formatStateUsing(fn (string $state): string => Locales::options()[$state] ?? $state),
                TextColumn::make('activity')->label(__('templates.fields.activity'))
                    ->formatStateUsing(fn (?string $state): string => ActivityCatalog::scopeLabel($state) ?? '')
                    ->placeholder(__('templates.form.activity_all'))->toggleable(),
                TextColumn::make('version')->label(__('templates.fields.version'))->sortable()->alignEnd(),
                IconColumn::make('is_active')->label(__('templates.fields.is_active'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('templates.fields.type'))->options(TemplateType::class),
                SelectFilter::make('locale')->label(__('templates.fields.locale'))->options(fn (): array => Locales::options()),
            ])
            ->recordActions([
                EditAction::make()->iconButton(),
                Actions::delete()->iconButton(),
            ]);
    }
}
