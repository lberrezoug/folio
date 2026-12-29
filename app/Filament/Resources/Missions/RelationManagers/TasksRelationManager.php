<?php

namespace App\Filament\Resources\Missions\RelationManagers;

use App\Enums\TaskStatus;
use App\Models\MissionTask;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('missions.tasks.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('missions.tasks.model_label');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label(__('missions.fields.task'))->required()->maxLength(255)->columnSpanFull(),
            Select::make('status')->label(__('missions.fields.status'))
                ->options(TaskStatus::class)
                ->default(TaskStatus::Todo->value)
                ->required()
                ->live(),
            DatePicker::make('due_on')->label(__('missions.fields.due_on')),
            // The state of an enum Select is the enum or its value depending on the moment.
            DatePicker::make('done_on')->label(__('missions.fields.done_on'))
                ->visible(fn (Get $get): bool => in_array($get('status'), [TaskStatus::Done, TaskStatus::Done->value], true)),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->reorderable('position')
            ->emptyStateHeading(__('missions.tasks.empty_heading'))
            ->emptyStateDescription(__('missions.tasks.empty_description'))
            ->columns([
                TextColumn::make('title')->label(__('missions.fields.task'))->searchable()
                    ->description(fn (MissionTask $record): ?string => $record->api_token_name === null ? null : __('api.origin.by', ['name' => $record->api_token_name])),
                TextColumn::make('status')->label(__('missions.fields.status'))->badge(),
                TextColumn::make('due_on')->label(__('missions.fields.due_on'))->date('d/m/Y')->placeholder('—'),
                TextColumn::make('done_on')->label(__('missions.fields.done_on'))->date('d/m/Y')->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
