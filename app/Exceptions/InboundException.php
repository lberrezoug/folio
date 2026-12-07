<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Inbound request rule not met. The French message is shown as is.
 */
class InboundException extends RuntimeException
{
    public static function alreadyHandled(): self
    {
        return new self(__('errors.inbound.already_handled'));
    }

    public static function noCompany(): self
    {
        return new self(__('errors.inbound.no_company'));
    }

    public static function opportunityExists(): self
    {
        return new self(__('errors.inbound.opportunity_exists'));
    }

    public static function contactAnonymized(): self
    {
        return new self(__('errors.inbound.contact_anonymized'));
    }

    public static function emailTaken(): self
    {
        return new self(__('errors.inbound.email_taken'));
    }
}
