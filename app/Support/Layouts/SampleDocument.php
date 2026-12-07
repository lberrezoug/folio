<?php

namespace App\Support\Layouts;

use App\Enums\InvoiceType;
use App\Enums\LayoutDocumentType;
use App\Enums\SalesDocumentType;
use App\Enums\ServiceUnit;
use App\Models\Company;
use App\Models\CreditNote;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Pdf\InvoicePdf;
use App\Pdf\SalesDocumentPdf;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Collection;

/**
 * Fictitious documents used to preview a layout. Built in memory only: nothing is saved
 * and no document number is consumed.
 */
final class SampleDocument
{
    private const LINES = [
        ['key' => 'service', 'quantity' => '5', 'unit' => ServiceUnit::Day, 'unit_price' => '45000.00', 'total' => '225000.00'],
        ['key' => 'support', 'quantity' => '1', 'unit' => ServiceUnit::Flat, 'unit_price' => '60000.00', 'total' => '60000.00'],
    ];

    private const TOTAL = '285000.00';

    public function __construct(private readonly SalesDocumentPdf $sales, private readonly InvoicePdf $invoices) {}

    public function html(LayoutDocumentType $type, string $locale, DocumentLayout $layout): string
    {
        return match ($type) {
            LayoutDocumentType::Quote, LayoutDocumentType::Proforma => $this->sales->html($this->salesDocument($type, $locale), $layout),
            LayoutDocumentType::Invoice => $this->invoices->html($this->invoice($locale), $layout),
            LayoutDocumentType::CreditNote => $this->invoices->creditNoteHtml($this->creditNote($locale), $layout),
        };
    }

    /**
     * Data of the four fictitious documents, as the PDF classes prepare them, in a language of
     * the documents: what the guard rails of the free editor measure the text against.
     *
     * @return list<array<string, mixed>>
     */
    public function data(string $locale): array
    {
        return Locales::run($locale, fn (): array => [
            $this->sales->data($this->salesDocument(LayoutDocumentType::Quote, $locale), null),
            $this->sales->data($this->salesDocument(LayoutDocumentType::Proforma, $locale), null),
            $this->invoices->invoiceData($this->invoice($locale), null),
            $this->invoices->creditNoteData($this->creditNote($locale), null),
        ]);
    }

    public function pdf(LayoutDocumentType $type, string $locale, DocumentLayout $layout): string
    {
        return match ($type) {
            LayoutDocumentType::Quote, LayoutDocumentType::Proforma => $this->sales->render($this->salesDocument($type, $locale), $layout),
            LayoutDocumentType::Invoice => $this->invoices->render($this->invoice($locale), $layout),
            LayoutDocumentType::CreditNote => $this->invoices->renderCreditNote($this->creditNote($locale), $layout),
        };
    }

    private function company(string $locale): Company
    {
        return (new Company)->forceFill([
            'legal_name' => self::text('client', $locale),
            'address' => self::text('address', $locale),
            'nif' => '000000000000000',
            'rc' => '00B0000000',
            'nis' => null,
            'locale' => $locale,
        ]);
    }

    private function salesDocument(LayoutDocumentType $type, string $locale): SalesDocument
    {
        $isQuote = $type === LayoutDocumentType::Quote;
        $document = (new SalesDocument)->forceFill([
            'type' => $isQuote ? SalesDocumentType::Quote : SalesDocumentType::Proforma,
            'number' => ($isQuote ? 'DEV' : 'PRO').'-'.now()->year.'-001',
            'issued_on' => now()->toDateString(),
            'valid_until' => now()->addDays(30)->toDateString(),
            'subject' => self::text('subject', $locale),
            'payment_terms' => self::text('payment_terms', $locale),
            'total' => self::TOTAL,
            'locale' => $locale,
        ]);

        return $document
            ->setRelation('company', $this->company($locale))
            ->setRelation('contact', null)
            ->setRelation('lines', new Collection(array_map(
                fn (array $line): SalesDocumentLine => (new SalesDocumentLine)->forceFill(self::line($line, $locale)),
                self::LINES,
            )));
    }

    private function invoice(string $locale): Invoice
    {
        $invoice = (new Invoice)->forceFill([
            'type' => InvoiceType::Standard,
            'number' => 'FAC-'.now()->year.'-001',
            'issued_on' => now()->toDateString(),
            'due_on' => now()->addDays(30)->toDateString(),
            'subject' => self::text('subject', $locale),
            'payment_terms' => self::text('payment_terms', $locale),
            'total' => self::TOTAL,
            'client_snapshot' => null,
            'locale' => $locale,
        ]);

        return $invoice
            ->setRelation('company', $this->company($locale))
            ->setRelation('contact', null)
            ->setRelation('quote', null)
            ->setRelation('lines', new Collection(array_map(
                fn (array $line): InvoiceLine => (new InvoiceLine)->forceFill(self::line($line, $locale) + ['deducted_invoice_id' => null]),
                self::LINES,
            )));
    }

    private function creditNote(string $locale): CreditNote
    {
        $creditNote = (new CreditNote)->forceFill([
            'number' => 'AV-'.now()->year.'-001',
            'issued_on' => now()->toDateString(),
            'reason' => self::text('reason', $locale),
            'amount' => self::TOTAL,
        ]);

        return $creditNote->setRelation('invoice', $this->invoice($locale));
    }

    /**
     * @param  array{key: string, quantity: string, unit: ServiceUnit, unit_price: string, total: string}  $line
     * @return array<string, mixed>
     */
    private static function line(array $line, string $locale): array
    {
        return [
            'description' => self::text($line['key'], $locale),
            'quantity' => $line['quantity'],
            'unit' => $line['unit'],
            'unit_price' => $line['unit_price'],
            'total' => $line['total'],
        ];
    }

    private static function text(string $key, string $locale): string
    {
        return (string) __('layouts.sample.'.$key, [], $locale);
    }
}
