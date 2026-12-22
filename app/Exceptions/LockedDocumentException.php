<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Operation refused on a locked document or in an incompatible status.
 * The message, in French, is shown as is to the user.
 */
class LockedDocumentException extends RuntimeException
{
    public static function locked(string $label, bool $feminine = false): self
    {
        return $feminine
            ? new self(__('errors.locked.locked_feminine', ['label' => $label]))
            : new self(__('errors.locked.locked', ['label' => $label]));
    }

    public static function numbered(string $label, bool $feminine = false): self
    {
        return $feminine
            ? new self(__('errors.locked.numbered_feminine', ['label' => $label]))
            : new self(__('errors.locked.numbered', ['label' => $label]));
    }

    /**
     * Accounting record (payment, credit note) kept for 10 years.
     */
    public static function inUse(string $label, string $by): self
    {
        return new self(__('errors.locked.in_use', ['label' => $label, 'by' => $by]));
    }

    public static function accountingRecord(string $label): self
    {
        return new self(__('errors.locked.accounting_record', ['label' => $label]));
    }

    public static function missingPrice(string $label): self
    {
        return new self(__('errors.locked.missing_price', ['label' => $label]));
    }

    public static function invalidTransition(string $label, string $expected): self
    {
        return new self(__('errors.locked.invalid_transition', ['label' => $label, 'expected' => $expected]));
    }
}
