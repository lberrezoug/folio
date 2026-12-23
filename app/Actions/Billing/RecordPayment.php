<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentMethod;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PipelineStage;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Collecting payment on an issued invoice: never more than the remaining amount due, never dated
 * in the future. The status is recalculated; a fully paid non-deposit invoice moves
 * the opportunity to the "paid" stage.
 */
final class RecordPayment
{
    /**
     * @param  array{public_id?: string, api_token_name?: string}  $origin  set when the payment comes from the API: an accounting record cannot be completed afterwards
     */
    public function handle(
        Invoice $invoice,
        CarbonImmutable $paidOn,
        string $amount,
        PaymentMethod $method,
        ?string $reference = null,
        ?string $attachmentPath = null,
        array $origin = [],
    ): Payment {
        // Two decimals (exception beyond that): the assigned object stays the one the model re-reads.
        $amount = BigDecimal::of($amount)->toScale(2);

        if (! $amount->isPositive()) {
            throw BillingException::notPositive(__('actions.subjects.payment_amount'));
        }

        if ($paidOn->startOfDay()->greaterThan(CarbonImmutable::today())) {
            throw BillingException::futurePayment();
        }

        return DB::transaction(function () use ($invoice, $paidOn, $amount, $method, $reference, $attachmentPath, $origin): Payment {
            $current = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($current->status === InvoiceStatus::Draft) {
                throw LockedDocumentException::invalidTransition($current->label(), __('actions.states.issued_f'));
            }

            if ($amount->isGreaterThan($current->remaining())) {
                throw BillingException::exceedsRemaining(__('actions.subjects.payment'), Money::number($current->remaining()));
            }

            $payment = new Payment;
            $payment->forceFill([
                'invoice_id' => $current->id,
                'paid_on' => $paidOn,
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
                'attachment_path' => $attachmentPath,
                ...$origin,
            ])->save();

            $current->refreshBalance();

            if ($current->status === InvoiceStatus::Paid && $current->type !== InvoiceType::Deposit) {
                $current->opportunity?->advanceTo(PipelineStage::paid());
            }

            $invoice->setRawAttributes($current->getAttributes(), sync: true);

            return $payment;
        });
    }
}
