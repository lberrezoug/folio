<?php

namespace App\Filament\Resources\Proformas\Pages;

use App\Filament\Resources\Proformas\ProformaResource;
use App\Models\SalesDocument;
use Filament\Resources\Pages\CreateRecord;

class CreateProforma extends CreateRecord
{
    protected static string $resource = ProformaResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'type' => ProformaResource::TYPE];
    }

    protected function afterCreate(): void
    {
        $record = $this->getRecord();

        if ($record instanceof SalesDocument) {
            $record->refreshTotal();
        }
    }
}
