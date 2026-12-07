<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\NumberedDocument;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Support\DocumentNumberer;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Credit note on an issued invoice, numbered AV- from creation: never more than
 * the remaining amount due. The invoice status is recalculated ("cancelled" if the
 * credit note covers everything with no payment).
 */
final class IssueCreditNote
{
    public function __construct(private readonly DocumentNumberer $numberer) {}

    public function handle(Invoice $invoice, string $amount, string $reason): CreditNote
    {
        // Two decimals (exception beyond that): the assigned object stays the one the model re-reads.
        $amount = BigDecimal::of($amount)->toScale(2);
        $reason = trim($reason);

        if (! $amount->isPositive()) {
            throw BillingException::notPositive(__('actions.subjects.credit_note_amount'));
        }

        if ($reason === '') {
            throw BillingException::missingReason();
        }

        // Counter row created outside the transaction: see DocumentNumberer::prepare().
        $this->numberer->prepare(NumberedDocument::CreditNote);

        return DB::transaction(function () use ($invoice, $amount, $reason): CreditNote {
            $current = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($current->status === InvoiceStatus::Draft) {
                throw LockedDocumentException::invalidTransition($current->label(), __('actions.states.issued_f'));
            }

            if ($amount->isGreaterThan($current->remaining())) {
                throw BillingException::exceedsRemaining(__('actions.subjects.credit_note'), Money::number($current->remaining()));
            }

            $creditNote = new CreditNote;
            $creditNote->forceFill([
                'number' => $this->numberer->next(NumberedDocument::CreditNote),
                'invoice_id' => $current->id,
                'issued_on' => CarbonImmutable::today(),
                'reason' => $reason,
                'amount' => $amount,
            ])->save();

            $current->refreshBalance();
            $invoice->setRawAttributes($current->getAttributes(), sync: true);

            return $creditNote;
        }, DocumentNumberer::TRANSACTION_ATTEMPTS);
    }
}
