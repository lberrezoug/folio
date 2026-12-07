<?php

namespace App\Filament\Resources\Missions\RelationManagers;

use App\Enums\TimeSheetStatus;
use App\Models\Mission;
use App\Models\TimeEntry;
use App\Models\TimeSheet;
use App\Support\Duration;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Time spent, entered in hours and minutes, stored in minutes. A time entry
 * attached to a validated timesheet can no longer be edited or deleted.
 */
class TimeEntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'timeEntries';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('missions.time_entries.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('missions.time_entries.model_label');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('worked_on')->label(__('missions.fields.date'))->default(today()->toDateString())->maxDate(today())->required(),
            Select::make('mission_task_id')->label(__('missions.fields.task'))
                ->options(function (): array {
                    /** @var Mission $mission */
                    $mission = $this->getOwnerRecord();

                    return $mission->tasks()->pluck('title', 'id')->all();
                })
                ->placeholder('—'),
            TextInput::make('hours')->label(__('missions.fields.hours'))->integer()->minValue(0)->maxValue(24)->default(0)->required(),
            TextInput::make('minutes_part')->label(__('missions.fields.minutes'))->integer()->minValue(0)->maxValue(59)->default(0)->required(),
            Textarea::make('description')->label(__('missions.fields.description'))->required()->rows(2)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('worked_on', 'desc')
            ->emptyStateHeading(__('missions.time_entries.empty_heading'))
            ->emptyStateDescription(__('missions.time_entries.empty_description'))
            ->columns([
                TextColumn::make('worked_on')->label(__('missions.fields.date'))->date('d/m/Y')->sortable(),
                TextColumn::make('task.title')->label(__('missions.fields.task'))->placeholder('—'),
                TextColumn::make('description')->label(__('missions.fields.description'))->limit(50),
                TextColumn::make('minutes')->label(__('missions.fields.duration'))
                    ->formatStateUsing(fn (int $state): string => Duration::hours($state))
                    ->summarize(Sum::make()->label(__('missions.fields.total'))->formatStateUsing(fn (mixed $state): string => Duration::hours((int) $state))),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(fn (array $data): array => self::toMinutes($data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->hidden(fn (TimeEntry $record): bool => self::isLocked($record))
                    ->mutateRecordDataUsing(fn (array $data): array => $data + [
                        'hours' => intdiv((int) $data['minutes'], 60),
                        'minutes_part' => (int) $data['minutes'] % 60,
                    ])
                    ->mutateDataUsing(fn (array $data): array => self::toMinutes($data)),
                DeleteAction::make()
                    ->hidden(fn (TimeEntry $record): bool => self::isLocked($record)),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function toMinutes(array $data): array
    {
        return ['minutes' => (int) $data['hours'] * 60 + (int) $data['minutes_part']] + Arr::except($data, ['hours', 'minutes_part']);
    }

    private static function isLocked(TimeEntry $entry): bool
    {
        return $entry->time_sheet_id !== null
            && TimeSheet::query()->whereKey($entry->time_sheet_id)->where('status', TimeSheetStatus::Validated->value)->exists();
    }
}
