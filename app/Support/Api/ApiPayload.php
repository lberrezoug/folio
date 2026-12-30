<?php

namespace App\Support\Api;

use App\Enums\InvoiceStatus;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Missions\MissionResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\ApiReference;
use App\Models\ApiRemoval;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\Payment;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Support\Locales;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * What the API returns, field by field. A model is never serialised as a whole: a new column
 * stays inside Folio until it is listed here (and in docs/openapi.yaml).
 */
final class ApiPayload
{
    /** The only currency of Folio (ISO 4217). */
    private const CURRENCY = 'DZD';

    /**
     * @return array<string, mixed>
     */
    public static function company(Company $company): array
    {
        return [
            'id' => $company->public_id,
            'legal_name' => $company->legal_name,
            'locale' => Locales::forClient($company->locale),
            'external_reference' => $company->apiReference?->reference,
            'url' => CompanyResource::getUrl('view', ['record' => $company->id], panel: 'app'),
            'revision' => ApiRevision::of($company),
            ...self::dates($company),
        ];
    }

    /**
     * What an invoice needs about its client. Never the notes.
     *
     * @return array<string, mixed>
     */
    public static function companyDetails(Company $company): array
    {
        return [
            ...self::company($company),
            'legal_form' => $company->legal_form?->value,
            'address' => $company->address,
            'nif' => $company->nif,
            'rc' => $company->rc,
            'nis' => $company->nis,
        ];
    }

    /**
     * Answer to a write on a company, a contact or a contract: nothing the token may not read.
     *
     * @return array<string, mixed>
     */
    public static function receipt(Company|Contact|Contract|Mission $record): array
    {
        return [
            'id' => $record->public_id,
            'external_reference' => $record->apiReference()->first()?->reference,
            'url' => match (true) {
                $record instanceof Company => CompanyResource::getUrl('view', ['record' => $record->id], panel: 'app'),
                $record instanceof Contact => ContactResource::getUrl('edit', ['record' => $record->id], panel: 'app'),
                $record instanceof Contract => ContractResource::getUrl('view', ['record' => $record->id], panel: 'app'),
                $record instanceof Mission => self::missionUrl($record),
            },
            'revision' => ApiRevision::of($record),
            ...self::dates($record),
        ];
    }

    /**
     * An anonymised contact keeps its identifier and loses everything about the person.
     *
     * @return array<string, mixed>
     */
    public static function contact(Contact $contact): array
    {
        $known = ! $contact->isAnonymized();

        return [
            'id' => $contact->public_id,
            'company_id' => $contact->company->public_id,
            'first_name' => $known ? $contact->first_name : null,
            'last_name' => $known ? $contact->last_name : null,
            'job_title' => $known ? $contact->job_title : null,
            'email' => $known ? $contact->email : null,
            'anonymized_at' => self::time($contact->anonymized_at),
            'external_reference' => $contact->apiReference?->reference,
            'url' => ContactResource::getUrl('edit', ['record' => $contact->id], panel: 'app'),
            'revision' => ApiRevision::of($contact),
            ...self::dates($contact),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function contactDetails(Contact $contact): array
    {
        return [
            ...self::contact($contact),
            'phone' => $contact->isAnonymized() ? null : $contact->phone,
            'is_signatory' => $contact->is_signatory,
            'is_billing_contact' => $contact->is_billing_contact,
            'locale' => $contact->locale,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function contract(Contract $contract): array
    {
        return [
            'id' => $contract->public_id,
            'company_id' => $contract->company->public_id,
            'type' => $contract->type->value,
            'reference' => $contract->number,
            'title' => $contract->title,
            'status' => $contract->status->value,
            'issued_on' => $contract->issued_on?->toDateString(),
            'signed_on' => $contract->signed_on?->toDateString(),
            'starts_on' => $contract->starts_on?->toDateString(),
            'ends_on' => $contract->ends_on?->toDateString(),
            'external_reference' => $contract->apiReference?->reference,
            'url' => ContractResource::getUrl('view', ['record' => $contract->id], panel: 'app'),
            'revision' => ApiRevision::of($contract),
            ...self::dates($contract),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function contractDetails(Contract $contract): array
    {
        return [
            ...self::contract($contract),
            'contact_id' => $contract->contact?->public_id,
            'quote_id' => $contract->quote?->public_id,
            'parent_id' => $contract->parent?->public_id,
            'currency' => self::CURRENCY,
            'amount' => $contract->amount === null ? null : (string) $contract->amount,
        ];
    }

    /**
     * A cancelled payment stays listed: it no longer counts in the invoice.
     *
     * @return array<string, mixed>
     */
    public static function payment(Payment $payment): array
    {
        return [
            'id' => $payment->public_id,
            'invoice_id' => $payment->invoice->public_id,
            'paid_on' => $payment->paid_on->toDateString(),
            'currency' => self::CURRENCY,
            'amount' => (string) $payment->amount,
            'method' => $payment->method->value,
            'reference' => $payment->reference,
            'external_reference' => $payment->apiReference?->reference,
            'cancelled_at' => self::time($payment->cancelled_at),
            ...self::dates($payment),
        ];
    }

    /**
     * Answer to an action on a quote: its number, not its amounts.
     *
     * @return array<string, mixed>
     */
    public static function issuedQuote(SalesDocument $quote): array
    {
        return [
            ...self::quoteReceipt($quote),
            'number' => $quote->number,
            'issued_on' => $quote->issued_on?->toDateString(),
            'valid_until' => $quote->valid_until?->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function issuedInvoice(Invoice $invoice): array
    {
        return [
            ...self::invoiceReceipt($invoice),
            'number' => $invoice->number,
            'issued_on' => $invoice->issued_on?->toDateString(),
            'due_on' => $invoice->due_on?->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function paymentReceipt(Payment $payment): array
    {
        return [
            'id' => $payment->public_id,
            'invoice_id' => $payment->invoice->public_id,
            'external_reference' => $payment->apiReference?->reference,
            ...self::dates($payment),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function creditNote(CreditNote $creditNote): array
    {
        return [
            'id' => $creditNote->public_id,
            'invoice_id' => $creditNote->invoice->public_id,
            'number' => $creditNote->number,
            'issued_on' => $creditNote->issued_on->toDateString(),
            'reason' => $creditNote->reason,
            'currency' => self::CURRENCY,
            'amount' => (string) $creditNote->amount,
            ...self::dates($creditNote),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function mission(Mission $mission): array
    {
        return [
            'id' => $mission->public_id,
            'company_id' => $mission->company->public_id,
            'title' => $mission->title,
            'status' => $mission->status->value,
            'starts_on' => $mission->starts_on?->toDateString(),
            'planned_end_on' => $mission->planned_end_on?->toDateString(),
            'ended_on' => $mission->ended_on?->toDateString(),
            'external_reference' => $mission->apiReference?->reference,
            'url' => self::missionUrl($mission),
            'revision' => ApiRevision::of($mission),
            ...self::dates($mission),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function missionDetails(Mission $mission): array
    {
        return [
            ...self::mission($mission),
            'contact_id' => $mission->contact?->public_id,
            'quote_id' => $mission->quote?->public_id,
            'contract_id' => $mission->contract?->public_id,
            'currency' => self::CURRENCY,
            'daily_rate' => $mission->daily_rate === null ? null : (string) $mission->daily_rate,
            'time_minutes' => (int) $mission->timeEntries()->sum('minutes'),
        ];
    }

    /**
     * Amounts are strings with two decimals, never floats.
     *
     * @return array<string, mixed>
     */
    public static function quote(SalesDocument $quote): array
    {
        $receipt = self::quoteReceipt($quote);

        return [
            ...array_slice($receipt, 0, 4),
            'contact_id' => $quote->contact?->public_id,
            'number' => $quote->number,
            'issued_on' => $quote->issued_on?->toDateString(),
            'valid_until' => $quote->valid_until?->toDateString(),
            'accepted_at' => self::time($quote->accepted_at),
            'currency' => self::CURRENCY,
            'total' => (string) $quote->total,
            ...array_slice($receipt, 4),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function quoteDetails(SalesDocument $quote): array
    {
        return [...self::quote($quote), 'lines' => $quote->lines->map(self::line(...))->all()];
    }

    /**
     * Answer to a creation. No amount: the token may write drafts without being allowed to read
     * quotes, and a repeated request also returns a quote issued since.
     *
     * @return array<string, mixed>
     */
    public static function quoteReceipt(SalesDocument $quote): array
    {
        // The one waiting for the acceptance first, then the latest mission.
        $mission = $quote->preparedMission ?? $quote->missions->first();

        return [
            'id' => $quote->public_id,
            'company_id' => $quote->company->public_id,
            'subject' => $quote->subject,
            'status' => $quote->status->value,
            'external_reference' => $quote->apiReference?->reference,
            'url' => self::quoteUrl($quote),
            'mission' => $mission === null ? null : ['id' => $mission->public_id, 'state' => self::missionState($mission)],
            ...self::dates($quote),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function invoice(Invoice $invoice): array
    {
        $receipt = self::invoiceReceipt($invoice);

        return [
            ...array_slice($receipt, 0, 6),
            'status' => $invoice->status->value,
            'contact_id' => $invoice->contact?->public_id,
            'mission_id' => $invoice->mission?->public_id,
            'number' => $invoice->number,
            'issued_on' => $invoice->issued_on?->toDateString(),
            'due_on' => $invoice->due_on?->toDateString(),
            'currency' => self::CURRENCY,
            'total' => (string) $invoice->total,
            'paid_total' => (string) $invoice->paid_total,
            'credited_total' => (string) $invoice->credited_total,
            'remaining' => (string) $invoice->remaining(),
            ...array_slice($receipt, 6),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function invoiceDetails(Invoice $invoice): array
    {
        $lines = $invoice->lines()->with('deductedInvoice')->get();

        return [...self::invoice($invoice), 'lines' => $lines->map(fn (InvoiceLine $line): array => [
            ...self::line($line),
            // A deposit already invoiced, taken off a balance: negative price.
            'deducted_invoice_id' => $line->deductedInvoice?->public_id,
        ])->all()];
    }

    /**
     * Answer to a creation, without amount: see quoteReceipt().
     *
     * @return array<string, mixed>
     */
    public static function invoiceReceipt(Invoice $invoice): array
    {
        return [
            'id' => $invoice->public_id,
            'company_id' => $invoice->company->public_id,
            'quote_id' => $invoice->quote?->public_id,
            'type' => $invoice->type->value,
            'subject' => $invoice->subject,
            // Without the payments, which are for the tokens allowed to read invoices.
            'status' => in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Cancelled], true) ? $invoice->status->value : InvoiceStatus::Issued->value,
            'external_reference' => $invoice->apiReference?->reference,
            'url' => InvoiceResource::getUrl('view', ['record' => $invoice->id], panel: 'app'),
            ...self::dates($invoice),
        ];
    }

    /**
     * Answer to the preparation of a mission. The identifiers stay the same once the mission
     * is created.
     *
     * @return array<string, mixed>
     */
    public static function quoteMission(PreparedMission|Mission $mission): array
    {
        /** @var SalesDocument $quote */
        $quote = $mission->quote;
        $reference = ApiReference::query()->where('type', ApiReferences::MISSION)->where('public_id', $mission->public_id)->first();

        return [
            'id' => $mission->public_id,
            'quote_id' => $quote->public_id,
            'title' => $mission->title,
            'state' => self::missionState($mission),
            'external_reference' => $reference?->reference,
            // A preparation is shown on the page of its quote.
            'url' => $mission instanceof Mission ? self::missionUrl($mission) : self::quoteUrl($quote),
            'tasks' => $mission instanceof Mission
                ? $mission->tasks()->get()->map(fn (MissionTask $task): array => ['id' => $task->public_id, 'title' => $task->title, 'status' => $task->status->value])->all()
                : array_map(fn (array $task): array => ['id' => $task['id'], 'title' => $task['title'], 'status' => 'todo'], $mission->tasks),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function task(MissionTask $task): array
    {
        return [
            'id' => $task->public_id,
            'mission_id' => $task->mission->public_id,
            'title' => $task->title,
            'status' => $task->status->value,
            'due_on' => $task->due_on?->toDateString(),
            'done_on' => $task->done_on?->toDateString(),
            'external_reference' => $task->apiReference?->reference,
            ...self::dates($task),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function removal(ApiRemoval $removal): array
    {
        return [
            'type' => $removal->type,
            'id' => $removal->public_id,
            'reason' => $removal->reason,
            'removed_at' => self::time($removal->removed_at),
        ];
    }

    /**
     * @return array{description: string, quantity: string, unit: string, unit_price: string|null, total: string}
     */
    private static function line(SalesDocumentLine|InvoiceLine $line): array
    {
        return [
            'description' => $line->description,
            'quantity' => (string) $line->quantity,
            'unit' => $line->unit->value,
            // Null: still to be completed in Folio.
            'unit_price' => $line->unit_price === null ? null : (string) $line->unit_price,
            'total' => (string) $line->total,
        ];
    }

    private static function missionState(PreparedMission|Mission $mission): string
    {
        return $mission instanceof Mission ? 'created' : 'prepared';
    }

    private static function missionUrl(Mission $mission): string
    {
        return MissionResource::getUrl('view', ['record' => $mission->id], panel: 'app');
    }

    private static function quoteUrl(SalesDocument $quote): string
    {
        return QuoteResource::getUrl('view', ['record' => $quote->id], panel: 'app');
    }

    /**
     * @return array{created_at: string|null, updated_at: string|null}
     */
    private static function dates(Model $record): array
    {
        return [
            'created_at' => self::time($record->getAttribute($record->getCreatedAtColumn())),
            'updated_at' => self::time($record->getAttribute($record->getUpdatedAtColumn())),
        ];
    }

    private static function time(?DateTimeInterface $time): ?string
    {
        return $time?->format(DateTimeInterface::ATOM);
    }
}
