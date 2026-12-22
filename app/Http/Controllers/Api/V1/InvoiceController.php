<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InvoiceType;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Support\Api\ApiInput;
use App\Support\Api\ApiInvoices;
use App\Support\Api\ApiPayload;
use App\Support\Api\ApiReferences;
use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Draft invoices (permission invoices:write). Issuing stays in the panel.
 */
class InvoiceController extends WriteController
{
    public function __construct(private readonly ApiInvoices $invoices, private readonly ApiReferences $references) {}

    public function standard(Request $request): JsonResponse
    {
        $input = ApiInput::read($request, self::DOCUMENT_FIELDS);
        $companyId = $input->string('company_id');
        $subject = $input->line('subject');
        $reference = $input->reference('external_reference');
        $lines = $this->lines($input);
        $company = $this->sharedCompany($companyId);

        if ($company === null) {
            return ApiResponse::notFound();
        }

        $contact = $this->contactOf($company, $input);
        $token = $this->token($request);

        return $this->once(
            $request,
            $reference,
            fn (Invoice $invoice): bool => $invoice->type === InvoiceType::Standard && $invoice->company_id === $company->id,
            fn (string $publicId): Invoice => $this->invoices->standard($token, $publicId, $company, $contact, $subject, $lines),
        );
    }

    public function deposit(Request $request, string $quote): JsonResponse
    {
        $input = ApiInput::read($request, ['external_reference', 'percent']);
        $reference = $input->reference('external_reference');
        $percent = $input->optionalInteger('percent', 1, 99);

        return $this->fromQuote($request, $quote, $reference, InvoiceType::Deposit, fn (SalesDocument $found, string $publicId): Invoice => $this->invoices
            ->deposit($this->token($request), $publicId, $found, $percent));
    }

    public function balance(Request $request, string $quote): JsonResponse
    {
        $reference = ApiInput::read($request, ['external_reference'])->reference('external_reference');

        return $this->fromQuote($request, $quote, $reference, InvoiceType::Balance, fn (SalesDocument $found, string $publicId): Invoice => $this->invoices
            ->balance($this->token($request), $publicId, $found));
    }

    /**
     * @param  Closure(SalesDocument, string): Invoice  $create
     */
    private function fromQuote(Request $request, string $quote, string $reference, InvoiceType $type, Closure $create): JsonResponse
    {
        $found = $this->sharedQuote($quote);

        return $found === null ? ApiResponse::notFound() : $this->once(
            $request,
            $reference,
            fn (Invoice $invoice): bool => $invoice->type === $type && $invoice->quote_id === $found->id,
            fn (string $publicId): Invoice => $create($found, $publicId),
        );
    }

    /**
     * @param  Closure(Invoice): bool  $matches  is the known invoice the one this request describes?
     * @param  Closure(string): Invoice  $create
     */
    private function once(Request $request, string $reference, Closure $matches, Closure $create): JsonResponse
    {
        return $this->references->once(
            ApiReferences::INVOICE,
            $reference,
            $this->token($request),
            function (string $publicId) use ($matches): JsonResponse {
                $invoice = Invoice::query()->where('public_id', $publicId)->first() ?? $this->deleted();

                return $matches($invoice) ? $this->respond(ApiPayload::invoiceReceipt($invoice), 200) : $this->conflict();
            },
            fn (string $publicId): JsonResponse => $this->respond(ApiPayload::invoiceReceipt($create($publicId)), 201),
        );
    }
}
