<?php

namespace App\Actions\Sales;

use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Exceptions\LockedDocumentException;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use Illuminate\Support\Facades\DB;

/**
 * Draft proforma based on an accepted quote (customer, subject, terms, lines).
 * It receives its PRO- number at its own issue.
 */
final class CreateProformaFromQuote
{
    public function handle(SalesDocument $quote): SalesDocument
    {
        if ($quote->type !== SalesDocumentType::Quote || $quote->status !== SalesDocumentStatus::Accepted) {
            throw LockedDocumentException::invalidTransition($quote->label(), __('actions.states.accepted_quote'));
        }

        return DB::transaction(function () use ($quote): SalesDocument {
            $proforma = new SalesDocument([
                'type' => SalesDocumentType::Proforma,
                'company_id' => $quote->company_id,
                'contact_id' => $quote->contact_id,
                'opportunity_id' => $quote->opportunity_id,
                'subject' => $quote->subject,
                'payment_terms' => $quote->payment_terms,
                'validity_days' => $quote->validity_days,
            ]);
            $proforma->source_quote_id = $quote->id;
            $proforma->save();

            $quote->lines->each(fn (SalesDocumentLine $line) => $proforma->lines()->create(
                $line->only(['position', 'service_id', 'description', 'quantity', 'unit', 'unit_price']),
            ));

            return $proforma->refresh();
        });
    }
}
