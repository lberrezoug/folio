<?php

namespace App\Documents\Pdf;

final readonly class PdfResult
{
    public function __construct(
        public string $bytes,
        public int $pageCount,
        public string $engine,
    ) {}
}
