<?php

namespace App\Filament\Resources\Missions\RelationManagers;

use App\Enums\InterventionResult;
use App\Filament\Support\PrivateDocumentUpload;
use App\Models\InterventionReport;
use App\Pdf\MissionDocumentPdf;
use App\Support\PlainText;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Intervention reports: the PDF is rendered from the kit template.
 */
class InterventionReportsRelationManager extends RelationManager
{
    protected static string $relationship = 'interventionReports';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('missions.intervention.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('missions.intervention.model_label');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('intervened_on')->label(__('missions.fields.date'))->default(today()->toDateString())->required(),
            TextInput::make('site')->label(__('missions.fields.site'))->maxLength(255),
            TimePicker::make('arrived_at')->label(__('missions.intervention.arrived_at'))->seconds(false)->format('H:i'),
            TimePicker::make('left_at')->label(__('missions.intervention.left_at'))->seconds(false)->format('H:i'),
            Textarea::make('request')->label(__('missions.intervention.request_reason'))->required()->rows(2)->columnSpanFull(),
            Textarea::make('work_done')->label(__('missions.intervention.work_done'))->required()->rows(4)->columnSpanFull(),
            Textarea::make('materials')->label(__('missions.intervention.materials'))->rows(3)->maxLength(2000)
                ->regex(PlainText::TEXT)->helperText(__('missions.intervention.materials_helper'))->columnSpanFull(),
            Select::make('result')->label(__('missions.fields.result'))->options(InterventionResult::class)->required(),
            Textarea::make('recommendations')->label(__('missions.intervention.recommendations'))->rows(2)->columnSpanFull(),
            PrivateDocumentUpload::make('attachments', 'intervention-reports', fn (BaseFileUpload $upload): ?array => ($record = $upload->getRecord()) instanceof InterventionReport ? $record->attachments : null)
                ->label(__('missions.intervention.attachments'))
                ->helperText(__('missions.intervention.attachments_helper'))
                ->multiple()
                ->maxFiles(InterventionReport::MAX_ATTACHMENTS)
                ->columnSpanFull(),
            TextInput::make('billed_hours')->label(__('missions.intervention.billed_hours'))->integer()->minValue(0)->maxValue(24),
            TextInput::make('billed_minutes_part')->label(__('missions.intervention.billed_minutes'))->integer()->minValue(0)->maxValue(59),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('intervened_on', 'desc')
            ->emptyStateHeading(__('missions.intervention.empty_heading'))
            ->emptyStateDescription(__('missions.intervention.empty_description'))
            ->columns([
                TextColumn::make('intervened_on')->label(__('missions.fields.date'))->date('d/m/Y')->sortable(),
                TextColumn::make('site')->label(__('missions.fields.site'))->placeholder('—'),
                TextColumn::make('request')->label(__('missions.fields.request'))->limit(40),
                TextColumn::make('result')->label(__('missions.fields.result'))->badge(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(fn (array $data): array => self::toMinutes($data)),
            ])
            ->recordActions([
                Action::make('pdf')
                    ->label('PDF')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->authorize('view')
                    ->action(function (InterventionReport $record): StreamedResponse {
                        $pdf = app(MissionDocumentPdf::class);
                        $content = $pdf->interventionReport($record);

                        return response()->streamDownload(function () use ($content): void {
                            echo $content;
                        }, $pdf->filename('rapport-intervention', $record->id), ['Content-Type' => 'application/pdf']);
                    }),
                $this->attachmentsAction(),
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data): array => $data + [
                        'billed_hours' => isset($data['billed_minutes']) ? intdiv((int) $data['billed_minutes'], 60) : null,
                        'billed_minutes_part' => isset($data['billed_minutes']) ? (int) $data['billed_minutes'] % 60 : null,
                    ])
                    ->mutateDataUsing(fn (array $data): array => self::toMinutes($data)),
                DeleteAction::make(),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    /**
     * The files are on the private disk: they only leave through this authenticated action.
     */
    private function attachmentsAction(): Action
    {
        return Action::make('attachments')
            ->label(__('missions.intervention.attachments_action'))
            ->icon(Heroicon::OutlinedPaperClip)
            ->color('gray')
            ->authorize('view')
            ->visible(fn (InterventionReport $record): bool => filled($record->attachments))
            ->modalHeading(__('missions.intervention.attachments'))
            ->modalSubmitActionLabel(__('missions.intervention.download'))
            ->schema(fn (InterventionReport $record): array => [
                Select::make('file')->label(__('missions.intervention.attachment'))
                    ->options(collect($record->attachments ?? [])->mapWithKeys(fn (string $path, int $index): array => [
                        (string) ($index + 1) => __('missions.intervention.attachment_n', ['number' => $index + 1, 'type' => strtoupper(pathinfo($path, PATHINFO_EXTENSION))]),
                    ])->all())
                    ->required(),
            ])
            ->action(function (InterventionReport $record, array $data): StreamedResponse {
                $path = (string) ($record->attachments[(int) $data['file'] - 1] ?? '');

                abort_if(! InterventionReport::isValidAttachmentPath($path) || ! Storage::disk('local')->exists($path), 404);

                return Storage::disk('local')->download($path, 'rapport-intervention-'.$record->id.'-piece-'.$data['file'].'.'.pathinfo($path, PATHINFO_EXTENSION));
            });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function toMinutes(array $data): array
    {
        $blank = blank($data['billed_hours'] ?? null) && blank($data['billed_minutes_part'] ?? null);

        return ['billed_minutes' => $blank ? null : (int) ($data['billed_hours'] ?? 0) * 60 + (int) ($data['billed_minutes_part'] ?? 0)]
            + Arr::except($data, ['billed_hours', 'billed_minutes_part']);
    }
}
