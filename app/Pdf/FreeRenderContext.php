<?php

namespace App\Pdf;

use App\Enums\PdfFont;
use App\Support\Layouts\Free\FreeDesign;

/**
 * What the free layout renderer needs while it builds the boxes of one document.
 *
 * @internal
 */
final readonly class FreeRenderContext
{
    /**
     * @param  array<string, mixed>  $data  data of the PDF class of the document
     */
    public function __construct(
        public FreeDesign $design,
        public array $data,
        public PdfFont $bodyFont,
        public string $accent,
    ) {}
}
