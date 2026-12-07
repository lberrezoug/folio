<?php

namespace App\Actions\Billing;

use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * Cancellation of a payment entered by mistake or rejected: it stays in the database
 * (accounting record), drops out of the totals, and the invoice status is recalculated.
 */
final class CancelPayment
{
    public function handle(Payment $payment, string $reason): void
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw BillingException::missingReason();
        }

        DB::transaction(function () use ($payment, $reason): void {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);
            $current = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($current->isCancelled()) {
                throw LockedDocumentException::accountingRecord($current->label());
            }

            $current->forceFill(['cancelled_at' => now(), 'cancellation_reason' => $reason])->save();
            $invoice->refreshBalance();

            $payment->setRawAttributes($current->getAttributes(), sync: true);
        });
    }
}
