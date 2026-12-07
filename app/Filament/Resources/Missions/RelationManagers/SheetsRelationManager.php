<?php

namespace App\Filament\Resources\Missions\RelationManagers;

use App\Actions\Missions\CreateMissionBalanceInvoice;
use App\Actions\Missions\FileSheetScan;
use App\Actions\Missions\IssueMissionSheet;
use App\Enums\MissionSheetKind;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Filament\Resources\Missions\Schemas\MissionSheetFields;
use App\Filament\Support\PrivateDocumentUpload;
use App\Models\AcceptanceReport;
use App\Models\Mission;
use App\Models\MissionSheet;
use App\Pdf\MissionDocumentPdf;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Mission sheets (kick-off, delivery, closing): a form per kind, the PDF is built from the kit template.
 * A draft can be edited and deleted; an issued sheet is frozen.
 */
class SheetsRelationManager extends RelationManager
{
    protected static string $relationship = 'sheets';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('missions.sheets.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('missions.sheets.model_label');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('kind')->label(__('missions.sheets.kind'))
                ->options(fn (?MissionSheet $record): array => $this->availableKinds($record))
                ->disabled(fn (?MissionSheet $record): bool => $record !== null)
                ->required()
                ->live()
                ->columnSpanFull(),
            ...$this->fieldsPerKind(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->emptyStateHeading(__('missions.sheets.empty_heading'))
            ->emptyStateDescription(__('missions.sheets.empty_description'))
            ->columns([
                TextColumn::make('kind')->label(__('missions.sheets.kind'))->badge(),
                // Computed from the record: a column whose state is null (a draft) would not be formatted.
                TextColumn::make('status')->label(__('missions.sheets.status'))
                    ->state(fn (MissionSheet $record): string => $record->issued_on === null
                        ? __('missions.sheets.draft')
                        : __('missions.sheets.issued_on', ['date' => $record->issued_on->format('d/m/Y')]))
                    ->badge()
                    ->color(fn (MissionSheet $record): string => $record->isIssued() ? 'success' : 'gray'),
                TextColumn::make('updated_at')->label(__('missions.sheets.updated'))->dateTime('d/m/Y H:i'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->visible(fn (): bool => $this->availableKinds() !== [])
                    ->modalWidth('3xl'),
            ])
            ->recordActions([
                $this->pdfAction(),
                $this->issueAction(),
                $this->fileScanAction(),
                $this->downloadScanAction(),
                EditAction::make()
                    ->modalWidth('3xl')
                    ->visible(fn (MissionSheet $record): bool => ! $record->isIssued())
                    ->using(function (MissionSheet $record, array $data, Action $action): MissionSheet {
                        // The sheet may have been issued elsewhere since the form was opened.
                        try {
                            $record->update($data);
                        } catch (LockedDocumentException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                            $action->halt();
                        }

                        return $record;
                    }),
                DeleteAction::make()
                    ->visible(fn (MissionSheet $record): bool => ! $record->isIssued())
                    ->using(function (MissionSheet $record, Action $action): bool {
                        // The sheet may have been issued elsewhere since the table was loaded.
                        if ($record->fresh()?->isIssued()) {
                            Notification::make()->danger()->title(LockedDocumentException::locked(__('actions.subjects.issued_sheet'), feminine: true)->getMessage())->send();
                            $action->halt();
                        }

                        return (bool) $record->delete();
                    }),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    /**
     * Kinds the owner can still create on this mission.
     *
     * @return array<string, string>
     */
    private function availableKinds(?MissionSheet $current = null): array
    {
        /** @var Mission $mission */
        $mission = $this->getOwnerRecord();
        $taken = $mission->sheets()->pluck('kind')->map(fn (MissionSheetKind $kind): string => $kind->value)->all();
        $options = [];

        foreach (MissionSheetFields::supported() as $kind) {
            if (! $kind->isUnique() || ! in_array($kind->value, $taken, true) || $current?->kind === $kind) {
                $options[$kind->value] = $kind->getLabel();
            }
        }

        return $options;
    }

    /**
     * Fields of each kind, shown according to the selected kind.
     *
     * @return list<Component>
     */
    private function fieldsPerKind(): array
    {
        $fields = [];

        foreach (MissionSheetFields::supported() as $kind) {
            foreach (MissionSheetFields::for($kind) as $field) {
                $fields[] = $field->visible(fn (Get $get): bool => $get('kind') === $kind->value);
            }
        }

        return $fields;
    }

    private function pdfAction(): Action
    {
        return Action::make('pdf')
            ->label('PDF')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize('view')
            ->action(function (MissionSheet $record): StreamedResponse {
                $pdf = app(MissionDocumentPdf::class);
                $content = $pdf->missionSheet($record);

                return response()->streamDownload(function () use ($content): void {
                    echo $content;
                }, $pdf->filename($record->kind->value.'-sheet', $record->id), ['Content-Type' => 'application/pdf']);
            });
    }

    private function issueAction(): Action
    {
        return Action::make('issue')
            ->label(__('missions.sheets.issue.label'))
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('success')
            ->authorize('update')
            ->visible(fn (MissionSheet $record): bool => ! $record->isIssued())
            ->requiresConfirmation()
            ->modalDescription(__('missions.sheets.issue.description'))
            ->action(function (MissionSheet $record, Action $action): void {
                try {
                    app(IssueMissionSheet::class)->handle($record);
                } catch (LockedDocumentException|MissionException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title(__('missions.sheets.issue.done'))->send();

                if ($record->kind === MissionSheetKind::Closing && rescue(fn (): bool => $this->balanceInvoiceIsDue($record), false)) {
                    Notification::make()->warning()->title(__('missions.sheets.issue.balance_reminder'))->send();
                }
            });
    }

    /**
     * A signed acceptance report allows a balance invoice that has not been created yet.
     */
    private function balanceInvoiceIsDue(MissionSheet $sheet): bool
    {
        $balance = app(CreateMissionBalanceInvoice::class);

        return $sheet->mission->acceptanceReports()->with('mission.quote')->get()
            ->contains(fn (AcceptanceReport $report): bool => $balance->proposes($report));
    }

    private function fileScanAction(): Action
    {
        return Action::make('fileScan')
            ->label(__('missions.sheets.scan.label'))
            ->icon(Heroicon::OutlinedDocumentArrowUp)
            ->color('success')
            ->authorize('update')
            ->visible(fn (MissionSheet $record): bool => $record->kind->acceptsSignedScan() && $record->isIssued() && $record->signed_file_path === null)
            ->modalDescription(__('missions.sheets.scan.description'))
            ->schema([
                PrivateDocumentUpload::make('scan', 'mission-sheets')->label(__('missions.sheets.scan.file'))
                    ->helperText(__('missions.upload_helper'))
                    ->required(),
            ])
            ->action(function (MissionSheet $record, Action $action, array $data): void {
                try {
                    app(FileSheetScan::class)->handle($record, (string) $data['scan']);
                } catch (Throwable $e) {
                    // The scan is attached to nothing: do not keep it, whatever the cause.
                    PrivateDocumentUpload::discard($data['scan']);

                    if (! $e instanceof MissionException && ! $e instanceof LockedDocumentException) {
                        throw $e;
                    }

                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title(__('missions.sheets.scan.done'))->send();
            });
    }

    /**
     * The file is on the private disk: it only leaves through this authenticated action.
     */
    private function downloadScanAction(): Action
    {
        return Action::make('downloadScan')
            ->label(__('missions.actions.signed_version'))
            ->icon(Heroicon::OutlinedPaperClip)
            ->color('gray')
            ->authorize('view')
            ->visible(fn (MissionSheet $record): bool => $record->signed_file_path !== null)
            ->action(function (MissionSheet $record): StreamedResponse {
                $path = (string) $record->signed_file_path;

                return Storage::disk('local')->download($path, $record->kind->value.'-sheet-signed-'.$record->id.'.'.pathinfo($path, PATHINFO_EXTENSION));
            });
    }
}
