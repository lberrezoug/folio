<?php

namespace App\Filament\Resources\Missions\Pages;

use App\Filament\Resources\Missions\Actions\MissionActions;
use App\Filament\Resources\Missions\MissionResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewMission extends ViewRecord
{
    protected static string $resource = MissionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...MissionActions::all(),
            EditAction::make(),
        ];
    }
}
