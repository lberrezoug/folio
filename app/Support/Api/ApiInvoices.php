<?php

namespace App\Support\Api;

use App\Actions\Billing\CreateBalanceInvoice;
use App\Actions\Billing\CreateDepositInvoice;
use App\Enums\InvoiceType;
use App\Enums\SalesDocumentStatus;
use App\Exceptions\BillingException;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Settings\DocumentSettings;

/**
 * Draft invoices created by the API, through the same actions as the panel. Nothing here
 * assigns a number: a draft is issued by a person.
 */
final class ApiInvoices
{
    public function __construct(
        private readonly DocumentSettings $settings,
        private readonly CreateDepositInvoice $deposits,
        private readonly CreateBalanceInvoice $balances,
    ) {}

    /**
     * @param  list<array{description: string, quantity: string, unit: string, unit_price: string|null}>  $lines
     */
    public function standard(ApiToken $token, string $publicId, Company $company, ?Contact $contact, string $subject, array $lines): Invoice
    {
        $invoice = Invoice::query()->create([
            'type' => InvoiceType::Standard,
            'company_id' => $company->id,
            'contact_id' => $contact?->id,
            'subject' => $subject,
            'payment_term_days' => $this->settings->payment_term_days,
        ]);

        foreach ($lines as $line) {
            $invoice->lines()->create($line);
        }

        return $this->mark($token, $publicId, $invoice->refresh());
    }

    public function deposit(ApiToken $token, string $publicId, SalesDocument $quote, ?int $percent): Invoice
    {
        $this->requireAccepted($quote);

        try {
            return $this->mark($token, $publicId, $this->deposits->handle($quote, $percent));
        } catch (BillingException) {
            ApiResponse::abort(409, 'invalid_state', 'The balance invoice of this quote is already issued.');
        }
    }

    public function balance(ApiToken $token, string $publicId, SalesDocument $quote): Invoice
    {
        $this->requireAccepted($quote);

        try {
            return $this->mark($token, $publicId, $this->balances->handle($quote));
        } catch (BillingException) {
            // The message of the exception is for the panel, and names the quote.
            $exists = Invoice::query()->where('quote_id', $quote->id)->where('type', InvoiceType::Balance->value)->exists();
            ApiResponse::abort(409, 'invalid_state', $exists
                ? 'This quote already has a balance invoice.'
                : 'A deposit invoice of this quote is still a draft: issue it or delete it in Folio first.');
        }
    }

    private function requireAccepted(SalesDocument $quote): void
    {
        if ($quote->status !== SalesDocumentStatus::Accepted) {
            ApiResponse::abort(409, 'invalid_state', 'This quote is not accepted.');
        }
    }

    private function mark(ApiToken $token, string $publicId, Invoice $invoice): Invoice
    {
        $invoice->forceFill(['public_id' => $publicId, 'api_token_name' => $token->name])->save();

        activity('crm')->performedOn($invoice)->causedByAnonymous()->event('api invoice created')
            ->withProperties(['token_id' => $token->id, 'token' => $token->name, 'type' => $invoice->type->value])
            ->log('Facture brouillon créée par l\'API');

        return $invoice;
    }
}
