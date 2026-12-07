<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\Actions\InvoiceActions;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Invoice;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

/**
 * Draft only: an issued invoice is refused by the `update` policy (403).
 */
class EditInvoice extends EditRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...InvoiceActions::all(),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    /**
     * Total recalculated with the deduction lines, which the form does not handle.
     */
    protected function afterSave(): void
    {
        $record = $this->getRecord();

        if ($record instanceof Invoice) {
            $record->refreshTotal();
        }
    }
}
