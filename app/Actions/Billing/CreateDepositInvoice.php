<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Enums\ServiceUnit;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Settings\DocumentSettings;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Draft deposit invoice on an accepted quote: a line "Acompte de
 * 40 % sur devis DEV-... - objet" (sales kit), payable on receipt.
 */
final class CreateDepositInvoice
{
    public function __construct(private readonly DocumentSettings $settings) {}

    public function handle(SalesDocument $quote, ?int $percent = null): Invoice
    {
        if ($quote->type !== SalesDocumentType::Quote || $quote->status !== SalesDocumentStatus::Accepted) {
            throw LockedDocumentException::invalidTransition($quote->label(), __('actions.states.accepted_quote'));
        }

        $percent ??= $this->settings->deposit_percent;

        if ($percent < 1 || $percent > 99) {
            throw BillingException::invalidPercent();
        }

        return DB::transaction(function () use ($quote, $percent): Invoice {
            // Total re-read from the database: the instance received may predate the last line.
            $quote = SalesDocument::query()->lockForUpdate()->findOrFail($quote->id);

            $balanceIssued = Invoice::query()
                ->where('quote_id', $quote->id)
                ->where('type', InvoiceType::Balance->value)
                ->where('status', '!=', InvoiceStatus::Draft->value)
                ->exists();

            if ($balanceIssued) {
                throw BillingException::balanceIssued((string) $quote->number);
            }

            $invoice = Invoice::query()->create([
                'type' => InvoiceType::Deposit,
                'company_id' => $quote->company_id,
                'contact_id' => $quote->contact_id,
                'opportunity_id' => $quote->opportunity_id,
                'quote_id' => $quote->id,
                'subject' => $quote->subject,
                'payment_term_days' => 0,
            ]);

            $invoice->lines()->create([
                'description' => "Acompte de {$percent} % sur devis {$quote->number} — {$quote->subject}",
                'quantity' => '1',
                'unit' => ServiceUnit::Flat,
                'unit_price' => $quote->total->multipliedBy($percent)->dividedBy(100, 2, RoundingMode::HalfUp),
            ]);

            return $invoice->refresh();
        });
    }
}
