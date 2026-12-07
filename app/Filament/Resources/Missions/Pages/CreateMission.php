<?php

namespace App\Filament\Resources\Missions\Pages;

use App\Actions\Missions\CreateMission as CreateMissionAction;
use App\Exceptions\MissionException;
use App\Filament\Resources\Missions\MissionResource;
use App\Models\Company;
use App\Models\Contract;
use App\Models\SalesDocument;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateMission extends CreateRecord
{
    protected static string $resource = MissionResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(CreateMissionAction::class)->handle(
                Company::query()->findOrFail($data['company_id']),
                $data,
                quote: filled($data['sales_document_id'] ?? null) ? SalesDocument::query()->find($data['sales_document_id']) : null,
                contract: filled($data['contract_id'] ?? null) ? Contract::query()->find($data['contract_id']) : null,
            );
        } catch (MissionException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
