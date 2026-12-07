<?php

namespace App\Filament\Resources\DocumentLayouts\Pages;

use App\Filament\Resources\DocumentLayouts\Concerns\EditsDocumentLayout;
use App\Filament\Resources\DocumentLayouts\DocumentLayoutResource;
use App\Models\DocumentLayout;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateDocumentLayout extends CreateRecord
{
    use EditsDocumentLayout;

    protected static string $resource = DocumentLayoutResource::class;

    public function mount(): void
    {
        parent::mount();

        // The preview shows this editor from the start, not the last one used.
        $this->autosave();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->saveLayout(new DocumentLayout, $data);
    }
}
