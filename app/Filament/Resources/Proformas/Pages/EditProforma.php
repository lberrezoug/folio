<?php

namespace App\Filament\Resources\Proformas\Pages;

use App\Filament\Resources\Proformas\ProformaResource;
use App\Filament\Resources\SalesDocuments\Actions\SalesDocumentActions;
use App\Filament\Resources\SalesDocuments\Concerns\RefreshesDocumentTotal;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditProforma extends EditRecord
{
    use RefreshesDocumentTotal;

    protected static string $resource = ProformaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...SalesDocumentActions::all(),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
