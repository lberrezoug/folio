<?php

namespace App\Filament\Resources\SalesDocuments\Actions;

use App\Actions\Missions\CreatePreparedMission;
use App\Enums\SalesDocumentStatus;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Filament\Resources\Missions\MissionResource;
use App\Models\Mission;
use App\Models\SalesDocument;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * What the user can do with a mission prepared through the API, on the page of its quote.
 */
class PreparedMissionActions
{
    /**
     * Needed only when a mission created by hand kept the preparation waiting.
     */
    public static function create(): Action
    {
        return Action::make('createPreparedMission')
            ->label(__('sales.prepared_mission.create'))
            ->icon(Heroicon::OutlinedBriefcase)
            ->requiresConfirmation()
            ->modalDescription(__('sales.prepared_mission.create_description'))
            ->visible(fn (SalesDocument $record): bool => $record->status === SalesDocumentStatus::Accepted && $record->preparedMission !== null)
            ->authorize(fn (): bool => auth()->user()?->can('create', Mission::class) ?? false)
            ->action(function (SalesDocument $record, Action $action): void {
                $prepared = $record->preparedMission()->first();

                if ($prepared === null) {
                    return;
                }

                try {
                    $mission = app(CreatePreparedMission::class)->handle($prepared);
                } catch (LockedDocumentException|MissionException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();

                    return;
                }

                if ($mission === null) {
                    return;
                }

                Notification::make()->success()->title(__('sales.prepared_mission.created'))->send();
                $action->redirect(MissionResource::getUrl('view', ['record' => $mission]));
            });
    }

    public static function delete(): Action
    {
        return Action::make('deletePreparedMission')
            ->label(__('sales.prepared_mission.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(__('sales.prepared_mission.delete_description'))
            // Not the "update" policy: the preparation is not part of a locked quote.
            ->authorize(fn (): bool => auth()->user()?->can('create', SalesDocument::class) ?? false)
            ->action(function (SalesDocument $record): void {
                $prepared = $record->preparedMission()->first();

                if ($prepared === null) {
                    return;
                }

                activity('crm')->performedOn($record)->event('prepared mission deleted')
                    ->withProperties(['title' => $prepared->title])->log('Mission préparée supprimée');
                $prepared->delete();
                $record->unsetRelation('preparedMission');

                Notification::make()->success()->title(__('sales.prepared_mission.deleted'))->send();
            });
    }
}
