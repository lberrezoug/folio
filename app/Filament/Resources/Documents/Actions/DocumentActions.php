<?php

namespace App\Filament\Resources\Documents\Actions;

use App\Actions\Documents\FinalizeDocument;
use App\Actions\Documents\ReviseDocument;
use App\Actions\Documents\SendDocumentVersion;
use App\Enums\DocumentStatus;
use App\Exceptions\DocumentException;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\TemplateRenderException;
use App\Filament\Resources\Documents\DocumentResource;
use App\Models\Document;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

/**
 * Document actions, shared by its edit and view pages.
 */
class DocumentActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [
            self::download(),
            self::send(),
            self::revise(),
            self::finalize(),
        ];
    }

    public static function download(): Action
    {
        return Action::make('download')
            ->label(__('documents.actions.download'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize('view')
            ->visible(fn (Document $record): bool => $record->status === DocumentStatus::Finalized)
            ->url(fn (Document $record): ?string => ($version = $record->latestVersion()) !== null
                ? route('filament.app.documents.versions.download', ['version' => $version])
                : null);
    }

    public static function send(): Action
    {
        return Action::make('send')
            ->label(__('documents.actions.send'))
            ->icon(Heroicon::OutlinedEnvelope)
            ->visible(fn (Document $record): bool => $record->status === DocumentStatus::Finalized
                && ($version = $record->latestVersion()) !== null
                && (auth()->user()?->can('send', $version) ?? false))
            ->modalDescription(fn (Document $record): string => trim(__('documents.send.description').' '
                .(($version = $record->latestVersion()) !== null ? app(SendDocumentVersion::class)->languageWarning($version) : '')))
            ->modalSubmitActionLabel(__('documents.send.submit'))
            ->fillForm(function (Document $record): array {
                $version = $record->latestVersion();

                try {
                    return $version !== null ? app(SendDocumentVersion::class)->defaults($version) : [];
                } catch (TemplateRenderException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return ['to' => $record->contact?->email, 'subject' => '', 'body' => ''];
                }
            })
            ->schema([
                TextInput::make('to')->label(__('documents.fields.recipient'))->email()->required()->maxLength(255),
                TextInput::make('subject')->label(__('documents.fields.subject'))->required()->maxLength(255),
                Textarea::make('body')->label(__('documents.fields.message'))->rows(10)->required()->maxLength(5000)
                    ->helperText(__('documents.send.body_helper')),
            ])
            ->action(function (Document $record, Action $action, array $data): void {
                $version = $record->latestVersion();

                try {
                    if ($version === null) {
                        throw DocumentException::fileMissing();
                    }

                    app(SendDocumentVersion::class)->handle($version, (string) $data['to'], (string) $data['subject'], (string) $data['body']);
                } catch (DocumentException|TemplateRenderException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title(__('documents.notifications.sent', ['email' => $data['to']]))->send();
            });
    }

    public static function revise(): Action
    {
        return Action::make('revise')
            ->label(__('documents.revise.label'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->authorize('revise')
            ->requiresConfirmation()
            ->modalHeading(__('documents.revise.label'))
            ->modalDescription(__('documents.revise.description'))
            ->modalSubmitActionLabel(__('documents.revise.submit'))
            ->action(self::guarded(function (Document $record, Action $action): void {
                app(ReviseDocument::class)->handle($record);

                Notification::make()->success()->title(__('documents.notifications.revised'))->send();
                $action->redirect(DocumentResource::getUrl('edit', ['record' => $record]));
            }));
    }

    public static function finalize(): Action
    {
        return Action::make('finalize')
            ->label(__('documents.finalize.label'))
            ->icon(Heroicon::OutlinedCheckBadge)
            ->authorize('finalize')
            ->requiresConfirmation()
            ->modalHeading(__('documents.finalize.heading'))
            ->modalDescription(__('documents.finalize.description'))
            ->modalSubmitActionLabel(__('documents.finalize.label'))
            ->action(self::guarded(function (Document $record, Action $action, Component $livewire): void {
                // From the edit page: the current input is saved first.
                if ($livewire instanceof EditRecord) {
                    $livewire->save(shouldRedirect: false, shouldSendSavedNotification: false);
                }

                $version = app(FinalizeDocument::class)->handle($record, auth()->user());

                Notification::make()->success()->title(__('documents.notifications.finalized', ['version' => $version->version]))->send();
                $action->redirect(DocumentResource::getUrl('view', ['record' => $record]));
            }));
    }

    /**
     * Shows a violated business rule instead of a 500 error.
     */
    private static function guarded(Closure $callback): Closure
    {
        return function (Document $record, Action $action, Component $livewire) use ($callback): void {
            try {
                $callback($record, $action, $livewire);
            } catch (DocumentException|LockedDocumentException|TemplateRenderException $exception) {
                Notification::make()->danger()->title($exception->getMessage())->send();
                $action->halt();
            }
        };
    }
}
