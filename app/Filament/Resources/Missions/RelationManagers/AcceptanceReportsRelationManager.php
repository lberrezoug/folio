<?php

namespace App\Filament\Resources\Missions\RelationManagers;

use App\Actions\Missions\CreateMissionBalanceInvoice;
use App\Actions\Missions\LiftReserves;
use App\Actions\Missions\SignAcceptanceReport;
use App\Enums\AcceptanceDecision;
use App\Enums\Area;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Support\PrivateDocumentUpload;
use App\Models\AcceptanceReport;
use App\Models\User;
use App\Pdf\MissionDocumentPdf;
use App\Support\PlainText;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Acceptance reports: created with the deliverables, signed by the client
 * (scan + decision), then frozen. The balance invoice is proposed as soon as the report
 * is signed without reservations or the reservations are lifted.
 */
class AcceptanceReportsRelationManager extends RelationManager
{
    protected static string $relationship = 'acceptanceReports';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('missions.acceptance.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('missions.acceptance.model_label');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('delivered_on')->label(__('missions.fields.delivered_handed_on'))->default(today()->toDateString()),
            // Stored as text, one deliverable per line (what the template prints): the form edits it as a list,
            // converted by toText() and toItems() around the create and edit actions.
            Repeater::make('deliverable_items')->label(__('missions.fields.deliverables'))
                ->simple(TextInput::make('item')->required()->maxLength(300)->regex(PlainText::LINE))
                ->minItems(1)
                ->maxItems(50)
                ->required()
                ->addActionLabel(__('missions.acceptance.add_deliverable'))
                ->helperText(__('missions.acceptance.deliverables_helper'))
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->emptyStateHeading(__('missions.acceptance.empty_heading'))
            ->emptyStateDescription(__('missions.acceptance.empty_description'))
            ->columns([
                TextColumn::make('delivered_on')->label(__('missions.fields.delivered_on'))->date('d/m/Y')->placeholder('—'),
                TextColumn::make('decision')->label(__('missions.fields.decision'))->badge()->placeholder(__('missions.acceptance.to_sign')),
                TextColumn::make('signed_on')->label(__('missions.fields.signed_on'))->date('d/m/Y')->placeholder('—'),
                TextColumn::make('reserves_lifted_on')->label(__('missions.fields.reserves_lifted_on'))->date('d/m/Y')->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()->mutateDataUsing(fn (array $data): array => self::toText($data)),
            ])
            ->recordActions([
                $this->pdfAction(),
                $this->signAction(),
                $this->liftReservesAction(),
                $this->balanceInvoiceAction(),
                $this->downloadSignedAction(),
                EditAction::make()
                    ->hidden(fn (AcceptanceReport $record): bool => $record->isSigned())
                    ->mutateRecordDataUsing(fn (array $data): array => self::toItems($data))
                    ->mutateDataUsing(fn (array $data): array => self::toText($data)),
                DeleteAction::make()->hidden(fn (AcceptanceReport $record): bool => $record->isSigned()),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    private function pdfAction(): Action
    {
        return Action::make('pdf')
            ->label('PDF')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize('view')
            ->action(function (AcceptanceReport $record): StreamedResponse {
                $pdf = app(MissionDocumentPdf::class);
                $content = $pdf->acceptanceReport($record);

                return response()->streamDownload(function () use ($content): void {
                    echo $content;
                }, $pdf->filename('pv-reception', $record->id), ['Content-Type' => 'application/pdf']);
            });
    }

    private function signAction(): Action
    {
        $is = fn (Get $get, AcceptanceDecision $decision): bool => in_array($get('decision'), [$decision, $decision->value], true);

        return Action::make('sign')
            ->label(__('missions.acceptance.sign.label'))
            ->icon(Heroicon::OutlinedDocumentArrowUp)
            ->color('success')
            ->authorize('update')
            ->visible(fn (AcceptanceReport $record): bool => ! $record->isSigned())
            ->modalDescription(__('missions.acceptance.sign.description'))
            ->modalSubmitActionLabel(__('missions.actions.save'))
            ->fillForm(['signed_on' => CarbonImmutable::today()->toDateString()])
            ->schema([
                PrivateDocumentUpload::make('signed_file', 'acceptance-reports')->label(__('missions.acceptance.sign.file'))
                    ->helperText(__('missions.upload_helper'))
                    ->required(),
                Radio::make('decision')->label(__('missions.acceptance.sign.decision'))
                    ->options(AcceptanceDecision::class)->required()->live(),
                Textarea::make('reserves')->label(__('missions.fields.reserves'))->rows(3)
                    ->visible(fn (Get $get): bool => $is($get, AcceptanceDecision::AcceptedWithReserves))
                    ->required(fn (Get $get): bool => $is($get, AcceptanceDecision::AcceptedWithReserves)),
                DatePicker::make('reserves_due_on')->label(__('missions.acceptance.sign.reserves_due_on'))
                    ->visible(fn (Get $get): bool => $is($get, AcceptanceDecision::AcceptedWithReserves))
                    ->required(fn (Get $get): bool => $is($get, AcceptanceDecision::AcceptedWithReserves)),
                Textarea::make('refusal_reason')->label(__('missions.acceptance.sign.refusal_reason'))->rows(3)
                    ->visible(fn (Get $get): bool => $is($get, AcceptanceDecision::Refused))
                    ->required(fn (Get $get): bool => $is($get, AcceptanceDecision::Refused)),
                DatePicker::make('signed_on')->label(__('missions.fields.signature_date'))->required()->maxDate(today()),
            ])
            ->action(function (AcceptanceReport $record, Action $action, array $data): void {
                try {
                    app(SignAcceptanceReport::class)->handle($record, $data, $data['signed_file']);
                } catch (Throwable $e) {
                    // The scan is attached to nothing: do not keep it, whatever the cause.
                    PrivateDocumentUpload::discard($data['signed_file']);

                    if (! $e instanceof MissionException && ! $e instanceof LockedDocumentException) {
                        throw $e;
                    }

                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()
                    ->title(app(CreateMissionBalanceInvoice::class)->proposes($record->fresh()) ? __('missions.acceptance.notifications.signed_balance') : __('missions.acceptance.notifications.signed'))
                    ->send();
            });
    }

    private function liftReservesAction(): Action
    {
        return Action::make('liftReserves')
            ->label(__('missions.acceptance.lift.label'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->authorize('update')
            ->visible(fn (AcceptanceReport $record): bool => $record->isSigned()
                && $record->decision === AcceptanceDecision::AcceptedWithReserves
                && $record->reserves_lifted_on === null)
            ->fillForm(['lifted_on' => CarbonImmutable::today()->toDateString()])
            ->schema([
                DatePicker::make('lifted_on')->label(__('missions.acceptance.lift.date'))->required()->maxDate(today()),
            ])
            ->action(function (AcceptanceReport $record, Action $action, array $data): void {
                try {
                    app(LiftReserves::class)->handle($record, CarbonImmutable::parse($data['lifted_on']));
                } catch (MissionException|LockedDocumentException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()
                    ->title(app(CreateMissionBalanceInvoice::class)->proposes($record->fresh()) ? __('missions.acceptance.notifications.lifted_balance') : __('missions.acceptance.notifications.lifted'))
                    ->send();
            });
    }

    /**
     * Invoicing from a mission also needs the right to write on accounting (the invoicing box for non-owners).
     */
    private static function mayInvoice(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->canWrite(Area::Accounting);
    }

    private function balanceInvoiceAction(): Action
    {
        return Action::make('balanceInvoice')
            ->label(__('missions.acceptance.balance_invoice.label'))
            ->icon(Heroicon::OutlinedReceiptPercent)
            ->authorize('update')
            ->visible(fn (AcceptanceReport $record): bool => self::mayInvoice() && app(CreateMissionBalanceInvoice::class)->proposes($record))
            ->action(function (AcceptanceReport $record, Action $action): void {
                try {
                    $invoice = app(CreateMissionBalanceInvoice::class)->handle($record);
                } catch (MissionException|BillingException|LockedDocumentException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title(__('missions.acceptance.balance_invoice.created'))->send();
                $this->redirect(InvoiceResource::getUrl('edit', ['record' => $invoice]));
            });
    }

    /**
     * The file is on the private disk: it only leaves through this authenticated action.
     */
    private function downloadSignedAction(): Action
    {
        return Action::make('downloadSigned')
            ->label(__('missions.actions.signed_version'))
            ->icon(Heroicon::OutlinedPaperClip)
            ->color('gray')
            ->authorize('view')
            ->visible(fn (AcceptanceReport $record): bool => $record->signed_file_path !== null)
            ->action(function (AcceptanceReport $record): StreamedResponse {
                $path = (string) $record->signed_file_path;

                return Storage::disk('local')->download($path, 'pv-signe-'.$record->id.'.'.pathinfo($path, PATHINFO_EXTENSION));
            });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function toText(array $data): array
    {
        $items = is_array($data['deliverable_items'] ?? null) ? $data['deliverable_items'] : [];

        return ['deliverables' => collect($items)
            ->map(fn (mixed $row): string => trim((string) (is_array($row) ? ($row['item'] ?? '') : $row)))
            ->filter(fn (string $line): bool => $line !== '')->implode("\n")] + Arr::except($data, ['deliverable_items']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function toItems(array $data): array
    {
        return ['deliverable_items' => collect(preg_split('/\R/', (string) ($data['deliverables'] ?? '')) ?: [])
            ->map(fn (string $line): string => trim($line))->filter(fn (string $line): bool => $line !== '')->values()->all()] + $data;
    }
}
