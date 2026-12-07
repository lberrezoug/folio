<?php

namespace App\Filament\Resources\Interactions;

use App\Filament\Resources\Interactions\Pages\CreateInteraction;
use App\Filament\Resources\Interactions\Pages\EditInteraction;
use App\Filament\Resources\Interactions\Pages\ListInteractions;
use App\Filament\Resources\Interactions\Schemas\InteractionForm;
use App\Filament\Resources\Interactions\Tables\InteractionsTable;
use App\Filament\Support\HidesNavigationIconInGlass;
use App\Models\Interaction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class InteractionResource extends Resource
{
    use HidesNavigationIconInGlass;

    protected static ?string $model = Interaction::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-chat';

    protected static ?int $navigationSort = 3;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('themes.prospecting');
    }

    public static function getModelLabel(): string
    {
        return __('interactions.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('interactions.plural_model_label');
    }

    public static function form(Schema $schema): Schema
    {
        return InteractionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return InteractionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInteractions::route('/'),
            'create' => CreateInteraction::route('/create'),
            'edit' => EditInteraction::route('/{record}/edit'),
        ];
    }
}
