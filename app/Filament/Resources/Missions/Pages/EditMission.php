<?php

namespace App\Filament\Resources\Missions\Pages;

use App\Actions\Missions\DeleteMission;
use App\Exceptions\MissionException;
use App\Filament\Resources\Missions\MissionResource;
use App\Models\Mission;
use App\Support\Duration;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;

class EditMission extends EditRecord
{
    protected static string $resource = MissionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make()
                ->modalDescription(fn (Mission $record): string => self::deletionNotice($record))
                // Nothing to confirm when it is impossible: the description says why.
                ->modalSubmitAction(fn (Action $action, Mission $record): Action|bool => $record->deletionBlockers() === [] ? $action : false)
                ->using(function (Mission $record): bool {
                    try {
                        app(DeleteMission::class)->handle($record);
                    } catch (MissionException) {
                        return false;
                    }

                    return true;
                })
                ->failureNotificationTitle(fn (Mission $record): string => MissionException::notDeletable($record->deletionBlockers())->getMessage()),
        ];
    }

    private static function deletionNotice(Mission $mission): string
    {
        $blockers = $mission->deletionBlockers();

        if ($blockers !== []) {
            return MissionException::notDeletable($blockers)->getMessage();
        }

        $minutes = (int) $mission->timeEntries()->sum('minutes');

        return __($minutes === 0 ? 'missions.delete.plain' : 'missions.delete.with_time', ['time' => Duration::hours($minutes)]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (filled($data['starts_on'] ?? null) && filled($data['planned_end_on'] ?? null)
            && CarbonImmutable::parse($data['planned_end_on'])->isBefore(CarbonImmutable::parse($data['starts_on']))) {
            Notification::make()->danger()->title(MissionException::endBeforeStart()->getMessage())->send();

            throw new Halt;
        }

        return $data;
    }
}
