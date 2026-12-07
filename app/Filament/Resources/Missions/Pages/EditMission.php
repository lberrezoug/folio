<?php

namespace App\Filament\Resources\Missions\Pages;

use App\Exceptions\MissionException;
use App\Filament\Resources\Missions\MissionResource;
use Carbon\CarbonImmutable;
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
            DeleteAction::make(),
        ];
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
