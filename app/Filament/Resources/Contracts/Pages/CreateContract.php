<?php

namespace App\Filament\Resources\Contracts\Pages;

use App\Actions\Contracts\CreateContract as CreateContractAction;
use App\Enums\ContractType;
use App\Exceptions\ContractException;
use App\Filament\Resources\Contracts\ContractResource;
use App\Models\Company;
use App\Models\Contract;
use App\Models\SalesDocument;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateContract extends CreateRecord
{
    protected static string $resource = ContractResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        // An empty field keeps the default value: type as title, quote amount.
        $input = array_filter(
            Arr::only($data, ['title', 'contact_id', 'starts_on', 'ends_on', 'amount', 'file_path']),
            fn (mixed $value): bool => filled($value),
        );

        try {
            return app(CreateContractAction::class)->handle(
                $data['type'] instanceof ContractType ? $data['type'] : ContractType::from($data['type']),
                Company::query()->findOrFail($data['company_id']),
                $input,
                filled($data['sales_document_id'] ?? null) ? SalesDocument::query()->findOrFail($data['sales_document_id']) : null,
                filled($data['parent_id'] ?? null) ? Contract::query()->findOrFail($data['parent_id']) : null,
            );
        } catch (ContractException $e) {
            Notification::make()->danger()->title(__('contracts.notifications.not_created'))->body($e->getMessage())->send();

            throw new Halt;
        }
    }
}
