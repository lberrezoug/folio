<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Compliance rule (law 18-07) not respected. The message, in French, is shown as is.
 */
class ComplianceException extends RuntimeException
{
    public static function alreadyAnonymized(): self
    {
        return new self(__('errors.compliance.already_anonymized'));
    }

    /**
     * @param  list<string>  $numbers
     */
    public static function missingSnapshot(array $numbers): self
    {
        return new self(__('errors.compliance.missing_snapshot', ['numbers' => implode(', ', $numbers)]));
    }
}
