<?php

namespace App\Enums;

use App\Settings\DocumentSettings;

/**
 * Documents numbered at issue, each with its annual counter
 * in the document_counters table.
 */
enum NumberedDocument: string
{
    case Quote = 'quote';
    case Proforma = 'proforma';
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';
    case Contract = 'contract';

    public function prefix(DocumentSettings $settings): string
    {
        return match ($this) {
            self::Quote => $settings->quote_prefix,
            self::Proforma => $settings->proforma_prefix,
            self::Invoice => $settings->invoice_prefix,
            self::CreditNote => $settings->credit_note_prefix,
            self::Contract => $settings->contract_prefix,
        };
    }
}
