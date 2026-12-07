<?php

namespace App\Pdf;

use App\Enums\PdfFont;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Single entry point for dompdf documents: applies the PDF fonts chosen by the owner.
 */
final class DompdfRenderer
{
    public function __construct(private readonly PdfTypography $typography) {}

    public function render(string $html, ?PdfFont $body = null, ?PdfFont $heading = null): string
    {
        return Pdf::loadHTML($this->typography->forDompdf($html, $body, $heading))->output();
    }
}
