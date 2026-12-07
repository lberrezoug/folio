<?php

namespace App\Filament\Resources\DocumentLayouts;

use App\Enums\LayoutDocumentType;
use App\Enums\LayoutStyle;
use App\Models\DocumentLayout;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

final class DocumentLayoutTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->emptyStateDescription(__('layouts.empty'))
            ->columns([
                TextColumn::make('name')->label(__('layouts.fields.name'))->searchable(),
                TextColumn::make('base_style')->label(__('layouts.fields.base_style'))
                    ->formatStateUsing(fn (LayoutStyle $state): string => $state->getLabel()),
                TextColumn::make('default_for')->label(__('layouts.fields.default_for'))->badge()->placeholder('-')
                    ->state(fn (DocumentLayout $record): array => array_map(
                        fn (string $type): string => LayoutDocumentType::from($type)->getLabel(),
                        $record->defaultTypes(),
                    )),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('duplicate')
                    ->label(__('layouts.duplicate'))
                    ->icon(Heroicon::OutlinedSquare2Stack)
                    ->color('gray')
                    ->visible(fn (): bool => auth()->user()?->can('create', DocumentLayout::class) ?? false)
                    ->action(function (DocumentLayout $record): void {
                        DocumentLayout::query()->create([
                            'name' => Str::limit(__('layouts.copy_name', ['name' => $record->name]), 80, ''),
                            'base_style' => $record->base_style,
                            'options' => $record->options,
                        ]);
                    }),
                DeleteAction::make()->modalDescription(__('layouts.delete_help')),
            ]);
    }
}
