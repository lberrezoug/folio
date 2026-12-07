<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Billing rule not respected (amount, remaining due, deposit in draft...).
 * The message, in French, is shown as is to the user.
 */
class BillingException extends RuntimeException
{
    public static function emptyInvoice(string $label): self
    {
        return new self(__('errors.billing.empty_invoice', ['label' => $label]));
    }

    public static function exceedsRemaining(string $what, string $remaining): self
    {
        return new self(__('errors.billing.exceeds_remaining', ['what' => $what, 'remaining' => $remaining]));
    }

    public static function notPositive(string $what): self
    {
        return new self(__('errors.billing.not_positive', ['what' => $what]));
    }

    public static function futurePayment(): self
    {
        return new self(__('errors.billing.future_payment'));
    }

    public static function missingReason(): self
    {
        return new self(__('errors.billing.missing_reason'));
    }

    public static function invalidPercent(): self
    {
        return new self(__('errors.billing.invalid_percent'));
    }

    public static function balanceExists(string $quote): self
    {
        return new self(__('errors.billing.balance_exists', ['quote' => $quote]));
    }

    public static function balanceIssued(string $quote): self
    {
        return new self(__('errors.billing.balance_issued', ['quote' => $quote]));
    }

    public static function draftDeposit(string $quote): self
    {
        return new self(__('errors.billing.draft_deposit', ['quote' => $quote]));
    }
}
