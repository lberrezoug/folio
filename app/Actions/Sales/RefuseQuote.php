<?php

namespace App\Actions\Sales;

use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Exceptions\LockedDocumentException;
use App\Models\SalesDocument;
use Illuminate\Support\Facades\DB;

/**
 * The customer declines the quote: it becomes "refused" and is locked.
 */
final class RefuseQuote
{
    public function handle(SalesDocument $quote): void
    {
        DB::transaction(function () use ($quote): void {
            $current = SalesDocument::query()->lockForUpdate()->findOrFail($quote->id);

            if ($current->type !== SalesDocumentType::Quote || $current->status !== SalesDocumentStatus::Sent) {
                throw LockedDocumentException::invalidTransition($current->label(), __('actions.states.sent_quote'));
            }

            $quote->forceFill(['status' => SalesDocumentStatus::Refused])->save();
        });
    }
}
