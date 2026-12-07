<?php

namespace App\Filament\Resources\Proformas\Pages;

use App\Filament\Resources\Proformas\ProformaResource;
use App\Filament\Resources\SalesDocuments\Actions\SalesDocumentActions;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewProforma extends ViewRecord
{
    protected static string $resource = ProformaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...SalesDocumentActions::all(),
            EditAction::make(),
        ];
    }
}
