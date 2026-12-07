<?php

namespace App\Filament\Resources\Missions\RelationManagers;

use App\Filament\Resources\Missions\MissionResource;
use App\Filament\Resources\Missions\Tables\MissionsTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Missions of a company, a quote or a contract, read-only:
 * creation and actions go through the missions resource.
 */
class MissionsRelationManager extends RelationManager
{
    protected static string $relationship = 'missions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('missions.relation_title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('missions.model_label');
    }

    protected static ?string $relatedResource = MissionResource::class;

    public function table(Table $table): Table
    {
        return MissionsTable::configure($table);
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
