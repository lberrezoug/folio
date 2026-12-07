<?php

namespace App\Filament\Resources\Quotes\Pages;

use App\Filament\Resources\Quotes\QuoteResource;
use App\Filament\Resources\SalesDocuments\Actions\SalesDocumentActions;
use App\Filament\Resources\SalesDocuments\Concerns\RefreshesDocumentTotal;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditQuote extends EditRecord
{
    use RefreshesDocumentTotal;

    protected static string $resource = QuoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...SalesDocumentActions::all(),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
