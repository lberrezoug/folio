<?php

namespace App\Filament\Resources\Missions\RelationManagers;

use App\Actions\Missions\BuildTimeSheet;
use App\Actions\Missions\CreateTimeAndMaterialsInvoice;
use App\Actions\Missions\ValidateTimeSheet;
use App\Enums\Area;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Support\PrivateDocumentUpload;
use App\Models\Mission;
use App\Models\TimeSheet;
use App\Models\User;
use App\Pdf\TimeSheetPdf;
use App\Settings\MissionSettings;
use App\Support\Duration;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Monthly timesheets: prepared from the entered times, validated by the
 * client (which freezes the times), then invoiced on a time-and-materials basis.
 */
class TimeSheetsRelationManager extends RelationManager
{
    protected static string $relationship = 'timeSheets';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('missions.time_sheets.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('missions.time_sheets.model_label');
    }

    public function table(Table $table): Table
    {
        return $table
            ->emptyStateHeading(__('missions.time_sheets.empty_heading'))
            ->emptyStateDescription(__('missions.time_sheets.empty_description'))
            ->columns([
                TextColumn::make('period')->label(__('missions.fields.month'))->state(fn (TimeSheet $record): string => $record->label()),
                TextColumn::make('total_minutes')->label(__('missions.fields.time'))
                    ->formatStateUsing(fn (TimeSheet $record): string => __('missions.time_sheets.duration_with_days', [
                        'duration' => Duration::hours($record->total_minutes),
                        'days' => str_replace('.', ',', (string) $record->days(app(MissionSettings::class)->hours_per_day)),
                    ])),
                TextColumn::make('status')->label(__('missions.fields.status'))->badge(),
                TextColumn::make('validated_on')->label(__('missions.fields.validated_on'))->date('d/m/Y')->placeholder('—'),
            ])
            ->headerActions([
                $this->buildAction(),
            ])
            ->recordActions([
                $this->pdfAction(),
                $this->validateAction(),
                $this->invoiceAction(),
                $this->downloadSignedAction(),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    /**
     * Invoicing from a mission also needs the right to write on accounting (the invoicing box for non-owners).
     */
    private static function mayInvoice(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->canWrite(Area::Accounting);
    }

    private function buildAction(): Action
    {
        return Action::make('build')
            ->label(__('missions.time_sheets.build.label'))
            ->icon(Heroicon::OutlinedClipboardDocumentList)
            ->authorize('create')
            ->modalSubmitActionLabel(__('missions.time_sheets.build.submit'))
            ->fillForm(['month' => CarbonImmutable::today()->subMonthNoOverflow()->format('Y-m')])
            ->schema([
                TextInput::make('month')->label(__('missions.time_sheets.build.month'))->required()->rules(['required', 'date_format:Y-m'])
                    ->helperText(__('missions.time_sheets.build.helper')),
            ])
            ->action(function (Action $action, array $data): void {
                /** @var Mission $mission */
                $mission = $this->getOwnerRecord();
                $month = CarbonImmutable::createFromFormat('!Y-m', $data['month']);

                try {
                    app(BuildTimeSheet::class)->handle($mission, $month->year, $month->month);
                } catch (MissionException|LockedDocumentException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title(__('missions.time_sheets.build.done'))->send();
            });
    }

    private function pdfAction(): Action
    {
        return Action::make('pdf')
            ->label('PDF')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize('view')
            ->action(function (TimeSheet $record): StreamedResponse {
                $pdf = app(TimeSheetPdf::class);
                $content = $pdf->render($record);

                return response()->streamDownload(function () use ($content): void {
                    echo $content;
                }, $pdf->filename($record), ['Content-Type' => 'application/pdf']);
            });
    }

    private function validateAction(): Action
    {
        return Action::make('validate')
            ->label(__('missions.time_sheets.validate.label'))
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->authorize('update')
            ->visible(fn (TimeSheet $record): bool => ! $record->isValidated())
            ->modalDescription(__('missions.time_sheets.validate.description'))
            ->modalSubmitActionLabel(__('missions.actions.save'))
            ->fillForm(['validated_on' => CarbonImmutable::today()->toDateString()])
            ->schema([
                TextInput::make('validated_by')->label(__('missions.time_sheets.validate.by'))->required()->maxLength(255),
                DatePicker::make('validated_on')->label(__('missions.time_sheets.validate.date'))->required()->maxDate(today()),
                PrivateDocumentUpload::make('signed_file', 'time-sheets')->label(__('missions.time_sheets.validate.file'))
                    ->helperText(__('missions.upload_helper')),
            ])
            ->action(function (TimeSheet $record, Action $action, array $data): void {
                try {
                    app(ValidateTimeSheet::class)->handle(
                        $record,
                        $data['validated_by'],
                        CarbonImmutable::parse($data['validated_on']),
                        $data['signed_file'] ?? null,
                    );
                } catch (Throwable $e) {
                    // The scan is attached to nothing: do not keep it, whatever the cause.
                    PrivateDocumentUpload::discard($data['signed_file'] ?? null);

                    if (! $e instanceof MissionException && ! $e instanceof LockedDocumentException) {
                        throw $e;
                    }

                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title(__('missions.time_sheets.validate.done'))->send();
            });
    }

    private function invoiceAction(): Action
    {
        return Action::make('timeAndMaterialsInvoice')
            ->label(__('missions.time_sheets.invoice.label'))
            ->icon(Heroicon::OutlinedReceiptPercent)
            ->authorize('update')
            ->visible(fn (TimeSheet $record): bool => self::mayInvoice() && $record->isValidated() && $record->invoice === null)
            ->action(function (TimeSheet $record, Action $action): void {
                try {
                    $invoice = app(CreateTimeAndMaterialsInvoice::class)->handle($record);
                } catch (MissionException|BillingException|LockedDocumentException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title(__('missions.time_sheets.invoice.created'))->send();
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
            ->visible(fn (TimeSheet $record): bool => $record->signed_file_path !== null)
            ->action(function (TimeSheet $record): StreamedResponse {
                $path = (string) $record->signed_file_path;

                return Storage::disk('local')->download($path, 'releve-signe-'.$record->id.'.'.pathinfo($path, PATHINFO_EXTENSION));
            });
    }
}
