<?php

namespace App\Filament\Resources\Contracts;

use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\Contracts\Pages\CreateContract;
use App\Filament\Resources\Contracts\Pages\EditContract;
use App\Filament\Resources\Contracts\Pages\ListContracts;
use App\Filament\Resources\Contracts\Pages\ViewContract;
use App\Filament\Resources\Contracts\Schemas\ContractForm;
use App\Filament\Resources\Contracts\Schemas\ContractInfolist;
use App\Filament\Resources\Contracts\Tables\ContractsTable;
use App\Filament\Resources\Missions\RelationManagers\MissionsRelationManager;
use App\Filament\Support\HidesNavigationIconInGlass;
use App\Models\Contract;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ContractResource extends Resource
{
    use HidesNavigationIconInGlass;
    use SentenceCaseLabels;

    protected static ?string $model = Contract::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-pen';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'contrats';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('themes.missions');
    }

    public static function getModelLabel(): string
    {
        return __('contracts.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('contracts.plural_model_label');
    }

    public static function form(Schema $schema): Schema
    {
        return ContractForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ContractInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ContractsTable::configure($table);
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Contract ? $record->label() : null;
    }

    public static function getRelations(): array
    {
        return [
            MissionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContracts::route('/'),
            'create' => CreateContract::route('/create'),
            'view' => ViewContract::route('/{record}'),
            'edit' => EditContract::route('/{record}/edit'),
        ];
    }
}
