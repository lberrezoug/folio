<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SalesDocumentStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Refused = 'refused';
    case Expired = 'expired';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => __('enums.sales_document_status.draft'),
            self::Sent => __('enums.sales_document_status.sent'),
            self::Accepted => __('enums.sales_document_status.accepted'),
            self::Refused => __('enums.sales_document_status.refused'),
            self::Expired => __('enums.sales_document_status.expired'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Sent => 'info',
            self::Accepted => 'success',
            self::Refused => 'danger',
            self::Expired => 'warning',
        };
    }

    /**
     * An accepted, refused or expired document can no longer be edited.
     */
    public function isLocked(): bool
    {
        return in_array($this, [self::Accepted, self::Refused, self::Expired], true);
    }
}
