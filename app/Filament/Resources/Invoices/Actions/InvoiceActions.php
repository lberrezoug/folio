<?php

namespace App\Filament\Resources\Invoices\Actions;

use App\Actions\Billing\IssueCreditNote;
use App\Actions\Billing\IssueInvoice;
use App\Actions\Billing\RecordPayment;
use App\Enums\PaymentMethod;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Filament\Support\ChooseLayoutAction;
use App\Filament\Support\PrivateDocumentUpload;
use App\Models\Invoice;
use App\Pdf\InvoicePdf;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Invoice page actions. Each is authorized by InvoicePolicy, so
 * hidden from the accountant, except the PDF download.
 */
class InvoiceActions
{
    private const AMOUNT_RULES = ['numeric', 'decimal:0,2', 'gt:0', 'lt:1000000000000'];

    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [
            self::downloadPdf(),
            ChooseLayoutAction::make(),
            self::issue(),
            self::recordPayment(),
            self::issueCreditNote(),
        ];
    }

    /**
     * Read-only: also open to the accountant.
     */
    public static function downloadPdf(): Action
    {
        return Action::make('downloadPdf')
            ->label(__('sales.actions.pdf'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize('view')
            ->action(function (Invoice $record): StreamedResponse {
                $pdf = app(InvoicePdf::class);
                $content = $pdf->render($record);

                return response()->streamDownload(function () use ($content): void {
                    echo $content;
                }, $pdf->filename($record), ['Content-Type' => 'application/pdf']);
            });
    }

    public static function issue(): Action
    {
        return Action::make('issue')
            ->label(__('invoices.actions.issue.label'))
            ->icon(Heroicon::OutlinedCheckBadge)
            ->authorize('issue')
            ->requiresConfirmation()
            ->modalDescription(__('invoices.actions.issue.description'))
            ->action(self::guarded(function (Invoice $record): void {
                app(IssueInvoice::class)->handle($record);

                Notification::make()->success()->title(__('invoices.actions.issue.issued', ['number' => $record->number]))->send();
            }));
    }

    /**
     * Payment receipt, with the transfer advice or scanned cheque as an attachment.
     */
    public static function recordPayment(): Action
    {
        return Action::make('recordPayment')
            ->label(__('invoices.actions.record_payment.label'))
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->authorize('recordPayment')
            ->modalSubmitActionLabel(__('invoices.actions.record_payment.submit'))
            ->fillForm(fn (Invoice $record): array => [
                'paid_on' => CarbonImmutable::today()->toDateString(),
                'amount' => (string) $record->remaining(),
                'method' => PaymentMethod::Transfer->value,
            ])
            ->schema([
                DatePicker::make('paid_on')->label(__('invoices.actions.record_payment.paid_on'))->required()->maxDate(today()),
                TextInput::make('amount')->label(__('invoices.actions.record_payment.amount'))->inputMode('decimal')->required()
                    ->rules(self::AMOUNT_RULES)->suffix('DA'),
                Select::make('method')->label(__('invoices.actions.record_payment.method'))->options(PaymentMethod::class)->required(),
                TextInput::make('reference')->label(__('invoices.actions.record_payment.reference'))->maxLength(255)
                    ->helperText(__('invoices.actions.record_payment.reference_helper')),
                PrivateDocumentUpload::make('attachment', 'payment-proofs')->label(__('invoices.actions.record_payment.attachment'))
                    ->helperText(__('invoices.actions.record_payment.attachment_helper')),
            ])
            ->action(self::guarded(function (Invoice $record, Action $action, array $data): void {
                $attachment = $data['attachment'] ?? null;

                try {
                    app(RecordPayment::class)->handle(
                        $record,
                        CarbonImmutable::parse($data['paid_on']),
                        (string) $data['amount'],
                        $data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::from($data['method']),
                        filled($data['reference'] ?? null) ? $data['reference'] : null,
                        $attachment,
                    );
                } catch (BillingException|LockedDocumentException $exception) {
                    // The document is attached to nothing: do not keep it.
                    PrivateDocumentUpload::discard($attachment);

                    throw $exception;
                }

                Notification::make()->success()->title(__('invoices.actions.record_payment.recorded', ['number' => $record->number]))->send();
            }));
    }

    public static function issueCreditNote(): Action
    {
        return Action::make('issueCreditNote')
            ->label(__('invoices.actions.issue_credit_note.label'))
            ->icon(Heroicon::OutlinedReceiptRefund)
            ->color('warning')
            ->authorize('issueCreditNote')
            ->modalDescription(__('invoices.actions.issue_credit_note.description'))
            ->modalSubmitActionLabel(__('invoices.actions.issue_credit_note.submit'))
            ->fillForm(fn (Invoice $record): array => ['amount' => (string) $record->remaining()])
            ->schema([
                TextInput::make('amount')->label(__('invoices.actions.issue_credit_note.amount'))->inputMode('decimal')->required()
                    ->rules(self::AMOUNT_RULES)->suffix('DA'),
                Textarea::make('reason')->label(__('invoices.actions.issue_credit_note.reason'))->required()->rows(2)->maxLength(500),
            ])
            ->action(self::guarded(function (Invoice $record, Action $action, array $data): void {
                $creditNote = app(IssueCreditNote::class)->handle($record, (string) $data['amount'], $data['reason']);

                Notification::make()->success()->title(__('invoices.actions.issue_credit_note.issued', ['number' => $creditNote->number]))->send();
            }));
    }

    /**
     * A business refusal (frozen invoice, amount above the remaining balance...) becomes a notification.
     */
    private static function guarded(Closure $callback): Closure
    {
        return function (Invoice $record, Action $action, array $data) use ($callback): void {
            try {
                $callback($record, $action, $data);
            } catch (BillingException|LockedDocumentException $exception) {
                Notification::make()->danger()->title($exception->getMessage())->send();
                $action->halt();
            }
        };
    }
}
