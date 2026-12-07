<?php

namespace App\Documents;

use App\Documents\Blocks\PricingSnapshot;
use App\Documents\Pdf\PdfResult;

/**
 * Result of a render: the PDF, the number of `[...]` fields still to fill in, and the pricing used.
 */
final readonly class RenderedDocument
{
    public function __construct(
        public PdfResult $pdf,
        public int $manualFields,
        public ?PricingSnapshot $pricing,
    ) {}
}
