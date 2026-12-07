<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceType;
use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Settings\DocumentSettings;
use Illuminate\Support\Facades\DB;

/**
 * Draft balance invoice for an accepted quote: it copies the quote lines and
 * deducts each issued deposit (SyncBalanceDeductions). Only one per quote.
 */
final class CreateBalanceInvoice
{
    public function __construct(
        private readonly DocumentSettings $settings,
        private readonly SyncBalanceDeductions $deductions,
    ) {}

    public function handle(SalesDocument $quote): Invoice
    {
        if ($quote->type !== SalesDocumentType::Quote || $quote->status !== SalesDocumentStatus::Accepted) {
            throw LockedDocumentException::invalidTransition($quote->label(), __('actions.states.accepted_quote'));
        }

        return DB::transaction(function () use ($quote): Invoice {
            // Lock on the quote: two simultaneous creations do not yield two balance invoices.
            SalesDocument::query()->lockForUpdate()->findOrFail($quote->id);

            $exists = Invoice::query()
                ->where('quote_id', $quote->id)
                ->where('type', InvoiceType::Balance->value)
                ->exists();

            if ($exists) {
                throw BillingException::balanceExists((string) $quote->number);
            }

            $invoice = Invoice::query()->create([
                'type' => InvoiceType::Balance,
                'company_id' => $quote->company_id,
                'contact_id' => $quote->contact_id,
                'opportunity_id' => $quote->opportunity_id,
                'quote_id' => $quote->id,
                'subject' => $quote->subject,
                'payment_term_days' => $this->settings->payment_term_days,
            ]);

            $quote->lines->each(fn (SalesDocumentLine $line) => $invoice->lines()->create(
                $line->only(['position', 'service_id', 'description', 'quantity', 'unit', 'unit_price']),
            ));

            $this->deductions->handle($invoice);

            return $invoice->refresh();
        });
    }
}
