<?php

namespace App\Filament\Resources\Missions\RelationManagers;

use App\Actions\Missions\ToggleChecklistItem;
use App\Enums\ChecklistPhase;
use App\Models\Mission;
use App\Models\MissionChecklistItem;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Launch and closing checklists, copied from the settings when the mission
 * is created; an item specific to the mission can be added.
 */
class ChecklistItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'checklistItems';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('missions.checklist.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('missions.checklist.model_label');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('phase')->label(__('missions.fields.phase'))->options(ChecklistPhase::class)->required(),
            TextInput::make('label')->label(__('missions.checklist.item'))->required()->maxLength(255),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultGroup(
                Group::make('phase')->label(__('missions.fields.phase'))
                    ->getTitleFromRecordUsing(fn (MissionChecklistItem $record): string => $record->phase->getLabel())
                    // "launch" before "closing": reverse alphabetical order.
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query->orderByDesc('phase')),
            )
            ->defaultSort('position')
            ->emptyStateHeading(__('missions.checklist.empty_heading'))
            ->emptyStateDescription(__('missions.checklist.empty_description'))
            ->columns([
                TextColumn::make('label')->label(__('missions.checklist.item')),
                TextColumn::make('checked_at')->label(__('missions.checklist.checked_at'))->dateTime('d/m/Y H:i')->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(function (array $data): array {
                        /** @var Mission $mission */
                        $mission = $this->getOwnerRecord();

                        return $data + ['position' => (int) $mission->checklistItems()->max('position') + 1];
                    }),
            ])
            ->recordActions([
                Action::make('toggle')
                    ->label(fn (MissionChecklistItem $record): string => $record->checked_at === null ? __('missions.checklist.check') : __('missions.checklist.uncheck'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->authorize('update')
                    ->action(fn (MissionChecklistItem $record) => app(ToggleChecklistItem::class)->handle($record)),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
