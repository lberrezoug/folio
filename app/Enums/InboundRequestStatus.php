<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum InboundRequestStatus: string implements HasColor, HasLabel
{
    /** Waiting for the owner's decision (a known contact may be proposed). */
    case New = 'new';
    /** Prospect created, or attached to a company or contact by the owner. */
    case Processed = 'processed';
    case Ignored = 'ignored';
    case Spam = 'spam';
    /** Auto-reply, bounce or Folio's own message: filed without review. */
    case Automatic = 'automatic';

    /** Deleted InboundRequest::RETENTION_DAYS after reception (the history keeps processed ones). */
    public const DISPOSABLE = [self::Processed, self::Ignored, self::Spam, self::Automatic];

    public function getLabel(): string
    {
        return match ($this) {
            self::New => __('enums.inbound_request_status.new'),
            self::Processed => __('enums.inbound_request_status.processed'),
            self::Ignored => __('enums.inbound_request_status.ignored'),
            self::Spam => __('enums.inbound_request_status.spam'),
            self::Automatic => __('enums.inbound_request_status.automatic'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'warning',
            self::Processed => 'success',
            self::Ignored, self::Automatic => 'gray',
            self::Spam => 'danger',
        };
    }
}
