<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Invoice;
use App\Pdf\InvoicePdf;
use App\Pdf\SalesDocumentPdf;
use App\Support\Api\ApiResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The PDF of a quote or an invoice, as the panel makes it (permission documents:read). A draft
 * carries its watermark.
 */
class PdfController extends WriteController
{
    public function quote(string $quote, SalesDocumentPdf $pdf): SymfonyResponse
    {
        $found = $this->sharedQuote($quote);

        return $found === null ? ApiResponse::notFound() : $this->pdf($pdf->render($found), $pdf->filename($found));
    }

    public function invoice(string $invoice, InvoicePdf $pdf): SymfonyResponse
    {
        $found = Invoice::query()->where('public_id', $invoice)->whereHas('company', $this->shared(...))->first();

        return $found === null ? ApiResponse::notFound() : $this->pdf($pdf->render($found), $pdf->filename($found));
    }

    private function pdf(string $content, string $filename): Response
    {
        return new Response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $filename, preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?? 'document.pdf'),
        ]);
    }
}
