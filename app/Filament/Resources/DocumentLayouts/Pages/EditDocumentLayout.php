<?php

namespace App\Filament\Resources\DocumentLayouts\Pages;

use App\Filament\Resources\DocumentLayouts\Concerns\EditsDocumentLayout;
use App\Filament\Resources\DocumentLayouts\DocumentLayoutResource;
use App\Models\DocumentLayout;
use App\Support\Layouts\Free\FreeStarters;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class EditDocumentLayout extends EditRecord
{
    use EditsDocumentLayout;

    protected static string $resource = DocumentLayoutResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // The preview shows this editor from the start, not the last one used.
        $this->autosave();
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->modalDescription(__('layouts.delete_help'))];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        if (! $record instanceof DocumentLayout) {
            return $data;
        }

        // A layout saved before an option existed shows its default, not an empty field.
        return [
            ...$data,
            'options' => $record->layoutOptions()->toArray(),
            'default_for' => $record->defaultTypes(),
            'free_design' => ($record->freeDesign() ?? FreeStarters::blank())->toArray(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof DocumentLayout) {
            throw new InvalidArgumentException('A document layout is expected.');
        }

        return $this->saveLayout($record, $data);
    }
}
