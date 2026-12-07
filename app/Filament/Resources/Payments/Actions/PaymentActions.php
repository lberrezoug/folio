<?php

namespace App\Filament\Resources\Payments\Actions;

use App\Actions\Billing\CancelPayment;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Models\Payment;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Row actions of a payment, on the invoice page as on the
 * "Encaissements" page.
 */
class PaymentActions
{
    /**
     * Read-only: also open to the accountant.
     */
    public static function downloadAttachment(): Action
    {
        return Action::make('downloadAttachment')
            ->label(__('payments.actions.attachment'))
            ->icon(Heroicon::OutlinedPaperClip)
            ->color('gray')
            ->authorize('view')
            ->visible(fn (Payment $record): bool => $record->attachment_path !== null)
            ->action(function (Payment $record): StreamedResponse {
                $path = (string) $record->attachment_path;
                $extension = pathinfo($path, PATHINFO_EXTENSION);

                return Storage::disk('local')->download($path, "{$record->invoice->number}-paiement-{$record->id}.{$extension}");
            });
    }

    /**
     * The payment stays in the database (accounting record) but is excluded from totals.
     */
    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label(__('payments.actions.cancel.label'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->authorize('cancel')
            ->modalDescription(__('payments.actions.cancel.description'))
            ->modalSubmitActionLabel(__('payments.actions.cancel.submit'))
            ->schema([
                Textarea::make('reason')->label(__('payments.actions.cancel.reason'))->required()->rows(2)->maxLength(500),
            ])
            ->action(function (Payment $record, Action $action, array $data): void {
                try {
                    app(CancelPayment::class)->handle($record, $data['reason']);
                } catch (BillingException|LockedDocumentException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title(__('payments.actions.cancel.cancelled'))->send();
            });
    }
}
