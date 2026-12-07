<?php

namespace App\Filament\Resources\SalesDocuments\Concerns;

use App\Models\SalesDocument;

/**
 * Edit pages: the total is recalculated after the lines are saved,
 * even if the Repeater deleted some without going through the model events.
 *
 * A document locked in the meantime does not get this far: Filament reloads
 * the record and rechecks the `update` policy (403).
 */
trait RefreshesDocumentTotal
{
    protected function afterSave(): void
    {
        $record = $this->getRecord();

        if ($record instanceof SalesDocument) {
            $record->refreshTotal();
        }
    }
}
