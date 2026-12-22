<?php

namespace App\Filament\Resources\SalesDocuments\Actions;

use App\Actions\Billing\CreateBalanceInvoice;
use App\Actions\Billing\CreateDepositInvoice;
use App\Actions\Documents\CreateDocument;
use App\Actions\Sales\AcceptQuote;
use App\Actions\Sales\CreateProformaFromQuote;
use App\Actions\Sales\IssueSalesDocument;
use App\Actions\Sales\RefuseQuote;
use App\Actions\Sales\SendSalesDocument;
use App\Enums\SalesDocumentType;
use App\Enums\TemplateType;
use App\Exceptions\BillingException;
use App\Exceptions\DocumentException;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Exceptions\TemplateRenderException;
use App\Filament\Resources\Documents\DocumentResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Proformas\ProformaResource;
use App\Filament\Support\ChooseLayoutAction;
use App\Filament\Support\PrivateDocumentUpload;
use App\Models\Document;
use App\Models\SalesDocument;
use App\Models\Template;
use App\Pdf\SalesDocumentPdf;
use App\Settings\DocumentSettings;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lifecycle actions shared by the quote and proforma pages.
 * Each is authorized by SalesDocumentPolicy, so hidden from the accountant.
 */
class SalesDocumentActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [
            self::downloadPdf(),
            ChooseLayoutAction::make(),
            self::generateProposal(),
            self::send(),
            self::issue(),
            self::accept(),
            self::refuse(),
            self::createProforma(),
            self::createDepositInvoice(),
            self::createBalanceInvoice(),
            self::downloadSigned(),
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
            ->action(function (SalesDocument $record): StreamedResponse {
                $pdf = app(SalesDocumentPdf::class);
                $content = $pdf->render($record);

                return response()->streamDownload(function () use ($content): void {
                    echo $content;
                }, $pdf->filename($record), ['Content-Type' => 'application/pdf']);
            });
    }

    /**
     * Sending by e-mail, PDF attached; a draft is issued along the way.
     */
    /**
     * Multi-page commercial proposal, generated from the quote using a brochure template.
     */
    public static function generateProposal(): Action
    {
        return Action::make('generateProposal')
            ->label(__('sales.actions.generate_proposal.label'))
            ->icon(Heroicon::OutlinedDocumentText)
            ->color('gray')
            ->visible(fn (SalesDocument $record): bool => $record->type === SalesDocumentType::Quote
                && (auth()->user()?->can('create', Document::class) ?? false)
                && self::brochureOptions() !== [])
            ->modalDescription(__('sales.actions.generate_proposal.description'))
            ->modalSubmitActionLabel(__('sales.actions.generate_proposal.submit'))
            ->fillForm(fn (SalesDocument $record): array => [
                'template_id' => array_key_first(self::brochureOptions()),
                'title' => CreateDocument::defaultTitle($record),
            ])
            ->schema([
                Select::make('template_id')->label(__('sales.actions.generate_proposal.template'))
                    ->options(fn (): array => self::brochureOptions())
                    ->required()
                    ->selectablePlaceholder(false),
                TextInput::make('title')->label(__('sales.actions.generate_proposal.title'))->required()->maxLength(255),
            ])
            ->action(function (SalesDocument $record, Action $action, array $data): void {
                try {
                    $document = app(CreateDocument::class)->handle(
                        $record,
                        Template::query()->findOrFail($data['template_id']),
                        (string) $data['title'],
                    );
                } catch (DocumentException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title(__('sales.actions.generate_proposal.created'))->send();
                $action->redirect(DocumentResource::getUrl('edit', ['record' => $document]));
            });
    }

    /**
     * @return array<int, string>
     */
    private static function brochureOptions(): array
    {
        return Template::query()
            ->where('type', TemplateType::Brochure->value)
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public static function send(): Action
    {
        return Action::make('send')
            ->label(__('sales.actions.send.label'))
            ->icon(Heroicon::OutlinedEnvelope)
            ->authorize('send')
            ->modalSubmitActionLabel(__('sales.actions.send.submit'))
            ->modalDescription(fn (SalesDocument $record): ?string => app(SendSalesDocument::class)->languageWarning($record))
            ->fillForm(function (SalesDocument $record): array {
                try {
                    return app(SendSalesDocument::class)->defaults($record);
                } catch (TemplateRenderException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return ['to' => $record->contact?->email, 'subject' => '', 'body' => ''];
                }
            })
            ->schema([
                TextInput::make('to')->label(__('sales.actions.send.to'))->email()->required()->maxLength(255),
                TextInput::make('subject')->label(__('sales.fields.subject'))->required()->maxLength(255),
                Textarea::make('body')->label(__('sales.actions.send.body'))->required()->rows(10)->maxLength(5000)
                    ->helperText(__('sales.actions.send.body_helper')),
            ])
            ->action(self::guarded(function (SalesDocument $record, Action $action, array $data): void {
                app(SendSalesDocument::class)->handle($record, $data['to'], $data['subject'], $data['body']);

                Notification::make()->success()
                    ->title(__('sales.actions.send.sending', ['type' => $record->type->getLabel(), 'number' => $record->number, 'to' => $data['to']]))
                    ->send();
            }));
    }

    public static function issue(): Action
    {
        return Action::make('issue')
            ->label(__('sales.actions.issue.label'))
            ->icon(Heroicon::OutlinedCheckBadge)
            ->authorize('issue')
            ->requiresConfirmation()
            ->modalDescription(__('sales.actions.issue.description'))
            ->action(self::guarded(function (SalesDocument $record): void {
                app(IssueSalesDocument::class)->handle($record);

                Notification::make()->success()->title(__('sales.actions.issue.issued', ['type' => $record->type->getLabel(), 'number' => $record->number]))->send();
            }));
    }

    /**
     * Upload of the scanned signed quote: PDF, PNG or JPG of at most 10 MB, renamed
     * to a UUID on the private disk. The quote becomes "accepted", the opportunity "Signed".
     */
    public static function accept(): Action
    {
        return Action::make('accept')
            ->label(__('sales.actions.accept.label'))
            ->icon(Heroicon::OutlinedDocumentCheck)
            ->color('success')
            ->authorize('accept')
            ->modalSubmitActionLabel(__('sales.actions.accept.submit'))
            ->schema([
                PrivateDocumentUpload::make('signed_file', 'signed-quotes')->label(__('sales.actions.accept.file'))
                    ->helperText(__('sales.actions.accept.file_helper'))
                    ->required(),
            ])
            ->action(self::guarded(function (SalesDocument $record, Action $action, array $data): void {
                try {
                    app(AcceptQuote::class)->handle($record, $data['signed_file']);
                } catch (LockedDocumentException|MissionException $exception) {
                    // The scan is attached to nothing: do not keep it.
                    PrivateDocumentUpload::discard($data['signed_file']);

                    throw $exception;
                }

                Notification::make()->success()->title(__('sales.actions.accept.accepted', ['number' => $record->number]))->send();
            }));
    }

    /**
     * Read-only: also open to the accountant.
     */
    public static function downloadSigned(): Action
    {
        return Action::make('downloadSigned')
            ->label(__('sales.actions.download_signed'))
            ->icon(Heroicon::OutlinedPaperClip)
            ->color('gray')
            ->authorize('view')
            ->visible(fn (SalesDocument $record): bool => $record->signed_file_path !== null)
            ->action(function (SalesDocument $record): StreamedResponse {
                $path = (string) $record->signed_file_path;
                $extension = pathinfo($path, PATHINFO_EXTENSION);

                return Storage::disk('local')->download($path, "{$record->number}-signe.{$extension}");
            });
    }

    public static function refuse(): Action
    {
        return Action::make('refuse')
            ->label(__('sales.actions.refuse.label'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->authorize('refuse')
            ->requiresConfirmation()
            ->modalDescription(__('sales.actions.refuse.description'))
            ->action(self::guarded(function (SalesDocument $record): void {
                app(RefuseQuote::class)->handle($record);

                Notification::make()->success()->title(__('sales.actions.refuse.refused', ['number' => $record->number]))->send();
            }));
    }

    public static function createProforma(): Action
    {
        return Action::make('createProforma')
            ->label(__('sales.actions.create_proforma.label'))
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->authorize('createProforma')
            ->action(self::guarded(function (SalesDocument $record, Action $action): void {
                $proforma = app(CreateProformaFromQuote::class)->handle($record);

                Notification::make()->success()->title(__('sales.actions.create_proforma.created'))->send();

                $action->redirect(ProformaResource::getUrl('edit', ['record' => $proforma]));
            }));
    }

    public static function createDepositInvoice(): Action
    {
        return Action::make('createDepositInvoice')
            ->label(__('sales.actions.deposit_invoice.label'))
            ->icon(Heroicon::OutlinedDocumentCurrencyDollar)
            ->authorize('createDepositInvoice')
            ->modalDescription(__('sales.actions.deposit_invoice.description'))
            ->modalSubmitActionLabel(__('sales.actions.deposit_invoice.submit'))
            ->fillForm(fn (): array => ['percent' => app(DocumentSettings::class)->deposit_percent])
            ->schema([
                TextInput::make('percent')->label(__('sales.actions.deposit_invoice.percent'))->integer()->required()->minValue(1)->maxValue(99)->suffix('%'),
            ])
            ->action(self::guarded(function (SalesDocument $record, Action $action, array $data): void {
                $invoice = app(CreateDepositInvoice::class)->handle($record, (int) $data['percent']);

                Notification::make()->success()->title(__('sales.actions.deposit_invoice.created'))->send();

                $action->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
            }));
    }

    public static function createBalanceInvoice(): Action
    {
        return Action::make('createBalanceInvoice')
            ->label(__('sales.actions.balance_invoice.label'))
            ->icon(Heroicon::OutlinedDocumentCurrencyDollar)
            ->authorize('createBalanceInvoice')
            ->requiresConfirmation()
            ->modalDescription(__('sales.actions.balance_invoice.description'))
            ->action(self::guarded(function (SalesDocument $record, Action $action): void {
                $invoice = app(CreateBalanceInvoice::class)->handle($record);

                Notification::make()->success()->title(__('sales.actions.balance_invoice.created'))->send();

                $action->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
            }));
    }

    /**
     * A business refusal (locked document, unexpected status, invoicing
     * rule) becomes a notification.
     */
    private static function guarded(Closure $callback): Closure
    {
        return function (SalesDocument $record, Action $action, array $data) use ($callback): void {
            try {
                $callback($record, $action, $data);
            } catch (BillingException|LockedDocumentException|MissionException|TemplateRenderException $exception) {
                Notification::make()->danger()->title($exception->getMessage())->send();
                $action->halt();
            }
        };
    }
}
