<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SalesDocumentType: string implements HasLabel
{
    case Quote = 'quote';
    case Proforma = 'proforma';

    public function getLabel(): string
    {
        return match ($this) {
            self::Quote => __('enums.sales_document_type.quote'),
            self::Proforma => __('enums.sales_document_type.proforma'),
        };
    }

    /**
     * Title printed at the top of the PDF.
     */
    public function title(): string
    {
        return match ($this) {
            self::Quote => __('client_documents.common.quote'),
            self::Proforma => __('client_documents.common.proforma'),
        };
    }

    public function numbered(): NumberedDocument
    {
        return match ($this) {
            self::Quote => NumberedDocument::Quote,
            self::Proforma => NumberedDocument::Proforma,
        };
    }
}
