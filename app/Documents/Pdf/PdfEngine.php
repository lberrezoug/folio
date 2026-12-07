<?php

namespace App\Documents\Pdf;

/**
 * Rendering engine for multi-page documents. A driver receives an already composed document
 * (safe HTML, produced by our views) and returns the PDF.
 */
interface PdfEngine
{
    public function render(PdfDocument $document): PdfResult;
}
