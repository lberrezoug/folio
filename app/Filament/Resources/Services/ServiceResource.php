<?php

namespace App\Filament\Resources\Services;

use App\Enums\ServiceUnit;
use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\Services\Pages\ManageServices;
use App\Filament\Support\HidesNavigationIconInGlass;
use App\Models\Service;
use App\Support\Locales;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * The price stays a string until the BigDecimal cast (no numeric() field).
 */
class ServiceResource extends Resource
{
    use HidesNavigationIconInGlass;
    use SentenceCaseLabels;

    protected static ?string $model = Service::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-grid';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return __('themes.sales');
    }

    public static function getModelLabel(): string
    {
        return __('catalog.service.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('catalog.service.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('catalog.service.navigation');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->label(__('catalog.fields.name'))->required()->maxLength(255)->columnSpanFull(),
                Textarea::make('description')->label(__('catalog.fields.description'))->rows(3)->columnSpanFull(),
                Select::make('unit')->label(__('catalog.fields.unit'))->options(ServiceUnit::class)->required()
                    ->default(ServiceUnit::Flat->value),
                TextInput::make('unit_price')->label(__('catalog.fields.unit_price'))
                    ->inputMode('decimal')->required()
                    ->rules(['numeric', 'decimal:0,2', 'gte:0', 'lt:1000000000000'])
                    ->suffix('DA'),
                Toggle::make('is_active')->label(__('catalog.fields.is_active'))->default(true)
                    ->helperText(__('catalog.fields.is_active_helper')),
                Section::make(__('catalog.translations.section'))
                    ->description(__('catalog.translations.help'))
                    ->collapsible()
                    ->columnSpanFull()
                    ->schema(fn (): array => array_merge(...array_map(fn (string $locale): array => [
                        TextInput::make("translations.{$locale}.name")
                            ->label(__('catalog.translations.name', ['language' => Locales::options()[$locale] ?? $locale]))
                            ->maxLength(255),
                        Textarea::make("translations.{$locale}.description")
                            ->label(__('catalog.translations.description', ['language' => Locales::options()[$locale] ?? $locale]))
                            ->rows(2),
                    ], array_values(array_diff(Locales::codes(), [Locales::forClient()]))))),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('catalog.fields.name'))->searchable()->sortable(),
                TextColumn::make('unit')->label(__('catalog.fields.unit')),
                TextColumn::make('unit_price')->label(__('catalog.fields.unit_price'))->alignEnd()
                    ->formatStateUsing(fn (Service $record): string => Money::format($record->unit_price)),
                IconColumn::make('is_active')->label(__('catalog.fields.is_active'))->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('catalog.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageServices::route('/'),
        ];
    }
}
