<?php

namespace App\Filament\Resources\Quotes\Pages;

use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\Opportunity;
use App\Models\SalesDocument;
use Filament\Resources\Pages\CreateRecord;

class CreateQuote extends CreateRecord
{
    protected static string $resource = QuoteResource::class;

    /**
     * Quote created from an opportunity (?opportunity=ID): client, contact and subject carried over.
     */
    protected function afterFill(): void
    {
        $opportunity = Opportunity::query()->find(request()->integer('opportunity'));

        if ($opportunity === null) {
            return;
        }

        $this->form->fill([
            ...$this->data ?? [],
            'company_id' => $opportunity->company_id,
            'contact_id' => $opportunity->contact_id,
            'opportunity_id' => $opportunity->id,
            'subject' => $opportunity->title,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'type' => QuoteResource::TYPE];
    }

    protected function afterCreate(): void
    {
        $record = $this->getRecord();

        if ($record instanceof SalesDocument) {
            $record->refreshTotal();
        }
    }
}
