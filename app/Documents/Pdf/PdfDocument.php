<?php

namespace App\Documents\Pdf;

/**
 * Document ready to render: a full-page cover, then the body with header and footer.
 */
final readonly class PdfDocument
{
    /**
     * @param  array<string, array<string, string>>  $fonts  family => ['R' => file, 'B' => ..., 'I' => ...]
     */
    public function __construct(
        public string $title,
        public string $css,
        public string $coverHtml,
        public string $bodyHtml,
        public string $headerHtml,
        public string $footerHtml,
        public string $coverBackground,
        public array $fonts,
    ) {}
}
