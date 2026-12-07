<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Numbering prefixes and default deadlines offered on documents.
 */
class DocumentSettings extends Settings
{
    public string $quote_prefix;

    public string $proforma_prefix;

    public string $invoice_prefix;

    public string $credit_note_prefix;

    public string $contract_prefix;

    public int $quote_validity_days;

    public int $payment_term_days;

    public int $deposit_percent;

    /** Text font of PDF documents (App\Enums\PdfFont value), null = as in the document theme. */
    public ?string $pdf_body_font;

    /** Heading font of PDF documents (App\Enums\PdfFont value), null = as in the document theme. */
    public ?string $pdf_heading_font;

    /** Owner's own general terms (PDF, private disk), attached to quotes instead of the "cgp" template. */
    public ?string $terms_file_path;

    public static function group(): string
    {
        return 'documents';
    }
}
