<?php

namespace App\Filament\Resources\Documents\Pages;

use App\Actions\Documents\SaveDocumentDraft;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\TemplateRenderException;
use App\Filament\Resources\Documents\Actions\DocumentActions;
use App\Filament\Resources\Documents\DocumentResource;
use App\Models\Document;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class EditDocument extends EditRecord
{
    protected static string $resource = DocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...DocumentActions::all(),
            DeleteAction::make(),
        ];
    }

    /**
     * Automatic draft save, triggered by the preview after a typing pause.
     * Silent: incomplete input (empty required field, half-typed variable) does not
     * interrupt the user, it is only reported in the preview bar.
     */
    public function autosave(): void
    {
        $record = $this->getRecord();

        if (! $record instanceof Document || ! (auth()->user()?->can('update', $record) ?? false)) {
            return;
        }

        try {
            $saved = app(SaveDocumentDraft::class)->handle($record, $this->form->getState());
        } catch (ValidationException) {
            $this->dispatch('document-save-failed', message: __('documents.notifications.draft_not_saved'));

            return;
        } catch (TemplateRenderException|LockedDocumentException $e) {
            $this->dispatch('document-save-failed', message: $e->getMessage());

            return;
        }

        // The preview reloads only if the draft has actually changed.
        if ($saved->wasChanged()) {
            $this->dispatch('document-saved');
        }
    }

    protected function afterSave(): void
    {
        $this->dispatch('document-saved');
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof Document) {
            throw new InvalidArgumentException('Un document est attendu.');
        }

        try {
            return app(SaveDocumentDraft::class)->handle($record, $data);
        } catch (TemplateRenderException|LockedDocumentException $e) {
            Notification::make()->danger()->title(__('documents.notifications.not_saved'))->body($e->getMessage())->send();

            throw new Halt;
        }
    }
}
