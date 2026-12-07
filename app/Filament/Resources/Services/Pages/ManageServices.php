<?php

namespace App\Filament\Resources\Services\Pages;

use App\Filament\Actions\GenerateServicesAction;
use App\Filament\Resources\Services\ServiceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageServices extends ManageRecords
{
    protected static string $resource = ServiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            GenerateServicesAction::make(),
            CreateAction::make(),
        ];
    }
}
