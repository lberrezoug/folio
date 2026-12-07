<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Dunning rule not respected. The message, in French, is shown as is.
 */
class DunningException extends RuntimeException
{
    public static function noRecipient(): self
    {
        return new self(__('errors.dunning.no_recipient'));
    }

    public static function invalidRecipient(): self
    {
        return new self(__('errors.dunning.invalid_recipient'));
    }

    public static function alreadyHandled(): self
    {
        return new self(__('errors.dunning.already_handled'));
    }

    public static function invoiceSettled(): self
    {
        return new self(__('errors.dunning.invoice_settled'));
    }

    public static function notAnEmail(): self
    {
        return new self(__('errors.dunning.not_an_email'));
    }

    public static function notALetter(): self
    {
        return new self(__('errors.dunning.not_a_letter'));
    }
}
