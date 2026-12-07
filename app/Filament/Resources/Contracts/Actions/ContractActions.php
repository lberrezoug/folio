<?php

namespace App\Filament\Resources\Contracts\Actions;

use App\Actions\Contracts\CancelContract;
use App\Actions\Contracts\IssueContract;
use App\Actions\Contracts\UploadSignedContract;
use App\Exceptions\ContractException;
use App\Exceptions\LockedDocumentException;
use App\Filament\Support\PrivateDocumentUpload;
use App\Models\Contract;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Contract page actions. Each is authorized by ContractPolicy, so
 * hidden from the accountant, except downloads.
 */
class ContractActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [
            self::downloadDocument(),
            self::downloadSigned(),
            self::issue(),
            self::uploadSigned(),
            self::cancel(),
        ];
    }

    /**
     * The owner's document, on the private disk: it only leaves through this authenticated action.
     */
    public static function downloadDocument(): Action
    {
        return Action::make('downloadDocument')
            ->label(__('contracts.actions.document'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize('view')
            ->visible(fn (Contract $record): bool => $record->file_path !== null)
            ->action(function (Contract $record): StreamedResponse {
                $path = (string) $record->file_path;
                $name = ($record->number ?? 'contrat-'.$record->id).'.'.pathinfo($path, PATHINFO_EXTENSION);

                return Storage::disk('local')->download($path, $name);
            });
    }

    /**
     * The file is on the private disk: it only leaves through this authenticated action.
     */
    public static function downloadSigned(): Action
    {
        return Action::make('downloadSigned')
            ->label(__('contracts.actions.signed_version'))
            ->icon(Heroicon::OutlinedPaperClip)
            ->color('gray')
            ->authorize('view')
            ->visible(fn (Contract $record): bool => $record->signed_file_path !== null)
            ->action(function (Contract $record): StreamedResponse {
                $path = (string) $record->signed_file_path;
                $extension = pathinfo($path, PATHINFO_EXTENSION);

                return Storage::disk('local')->download($path, "{$record->number}-signe.{$extension}");
            });
    }

    public static function issue(): Action
    {
        return Action::make('issue')
            ->label(__('contracts.issue.label'))
            ->icon(Heroicon::OutlinedCheckBadge)
            ->authorize('issue')
            ->requiresConfirmation()
            ->modalDescription(__('contracts.issue.description'))
            ->action(self::guarded(function (Contract $record): void {
                app(IssueContract::class)->handle($record);

                Notification::make()->success()->title(__('contracts.notifications.issued', ['label' => $record->label()]))->send();
            }));
    }

    public static function uploadSigned(): Action
    {
        return Action::make('uploadSigned')
            ->label(__('contracts.upload_signed.label'))
            ->icon(Heroicon::OutlinedDocumentArrowUp)
            ->color('success')
            ->authorize('uploadSigned')
            ->modalSubmitActionLabel(__('contracts.actions.save'))
            ->fillForm(['signed_on' => CarbonImmutable::today()->toDateString()])
            ->schema([
                PrivateDocumentUpload::make('signed_file', 'signed-contracts')->label(__('contracts.upload_signed.file'))
                    ->helperText(__('contracts.upload_signed.helper'))
                    ->required(),
                DatePicker::make('signed_on')->label(__('contracts.fields.signature_date'))->required()->maxDate(today()),
            ])
            ->action(self::guarded(function (Contract $record, Action $action, array $data): void {
                try {
                    app(UploadSignedContract::class)->handle($record, $data['signed_file'], CarbonImmutable::parse($data['signed_on']));
                } catch (ContractException|LockedDocumentException $exception) {
                    // The scan is attached to nothing: do not keep it.
                    PrivateDocumentUpload::discard($data['signed_file']);

                    throw $exception;
                }

                Notification::make()->success()->title(__('contracts.notifications.signed', ['label' => $record->label()]))->send();
            }));
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label(__('contracts.cancel.label'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->authorize('cancel')
            ->modalDescription(__('contracts.cancel.description'))
            ->modalSubmitActionLabel(__('contracts.cancel.label'))
            ->schema([
                Textarea::make('reason')->label(__('contracts.fields.reason'))->required()->rows(2)->maxLength(500),
            ])
            ->action(self::guarded(function (Contract $record, Action $action, array $data): void {
                app(CancelContract::class)->handle($record, $data['reason']);

                Notification::make()->success()->title(__('contracts.notifications.cancelled', ['label' => $record->label()]))->send();
            }));
    }

    /**
     * A business refusal (frozen contract, missing document...) becomes a notification.
     */
    private static function guarded(Closure $callback): Closure
    {
        return function (Contract $record, Action $action, array $data) use ($callback): void {
            try {
                $callback($record, $action, $data);
            } catch (ContractException|LockedDocumentException $exception) {
                Notification::make()->danger()->title($exception->getMessage())->send();
                $action->halt();
            }
        };
    }
}
