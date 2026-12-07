<?php

namespace App\Filament\Resources\Opportunities\Pages;

use App\Filament\Resources\Opportunities\OpportunityResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\Opportunity;
use App\Models\SalesDocument;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditOpportunity extends EditRecord
{
    protected static string $resource = OpportunityResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createQuote')
                ->label(__('opportunities.actions.create_quote'))
                ->icon(Heroicon::OutlinedDocumentPlus)
                ->authorize(fn (): bool => auth()->user()?->can('create', SalesDocument::class) ?? false)
                ->url(fn (Opportunity $record): string => QuoteResource::getUrl('create', ['opportunity' => $record->id])),
            DeleteAction::make(),
        ];
    }
}
