<?php

namespace App\Filament\Resources\Missions;

use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\Missions\Pages\CreateMission;
use App\Filament\Resources\Missions\Pages\EditMission;
use App\Filament\Resources\Missions\Pages\ListMissions;
use App\Filament\Resources\Missions\Pages\ViewMission;
use App\Filament\Resources\Missions\RelationManagers\AcceptanceReportsRelationManager;
use App\Filament\Resources\Missions\RelationManagers\ChecklistItemsRelationManager;
use App\Filament\Resources\Missions\RelationManagers\InterventionReportsRelationManager;
use App\Filament\Resources\Missions\RelationManagers\SheetsRelationManager;
use App\Filament\Resources\Missions\RelationManagers\TasksRelationManager;
use App\Filament\Resources\Missions\RelationManagers\TimeEntriesRelationManager;
use App\Filament\Resources\Missions\RelationManagers\TimeSheetsRelationManager;
use App\Filament\Resources\Missions\Schemas\MissionForm;
use App\Filament\Resources\Missions\Schemas\MissionInfolist;
use App\Filament\Resources\Missions\Tables\MissionsTable;
use App\Filament\Support\HidesNavigationIconInGlass;
use App\Models\Mission;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class MissionResource extends Resource
{
    use HidesNavigationIconInGlass;
    use SentenceCaseLabels;

    protected static ?string $model = Mission::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-briefcase';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'missions';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('themes.missions');
    }

    public static function getModelLabel(): string
    {
        return __('missions.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('missions.plural_model_label');
    }

    public static function form(Schema $schema): Schema
    {
        return MissionForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return MissionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MissionsTable::configure($table);
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Mission ? $record->title : null;
    }

    public static function getRelations(): array
    {
        return [
            TasksRelationManager::class,
            TimeEntriesRelationManager::class,
            InterventionReportsRelationManager::class,
            TimeSheetsRelationManager::class,
            AcceptanceReportsRelationManager::class,
            SheetsRelationManager::class,
            ChecklistItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMissions::route('/'),
            'create' => CreateMission::route('/create'),
            'view' => ViewMission::route('/{record}'),
            'edit' => EditMission::route('/{record}/edit'),
        ];
    }
}
