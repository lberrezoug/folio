<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Outside draft, the status is always derived from the amounts and the due date
 * (InvoiceStatusResolver), never chosen by hand.
 */
enum InvoiceStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Issued = 'issued';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Overdue = 'overdue';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => __('enums.invoice_status.draft'),
            self::Issued => __('enums.invoice_status.issued'),
            self::PartiallyPaid => __('enums.invoice_status.partially_paid'),
            self::Paid => __('enums.invoice_status.paid'),
            self::Overdue => __('enums.invoice_status.overdue'),
            self::Cancelled => __('enums.invoice_status.cancelled'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Issued => 'info',
            self::PartiallyPaid => 'warning',
            self::Paid => 'success',
            self::Overdue => 'danger',
            self::Cancelled => 'gray',
        };
    }

    /**
     * An issued invoice still awaits a payment or a credit note.
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::Issued, self::PartiallyPaid, self::Overdue], true);
    }
}
