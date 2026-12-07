<?php

use App\Actions\Billing\IssueCreditNote;
use App\Actions\Billing\IssueInvoice;
use App\Exceptions\LockedDocumentException;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Invoice;
use App\Pdf\InvoicePdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));

    $this->company = Company::factory()->create([
        'legal_name' => 'Numidia Pharma SPA',
        'address' => 'Zone industrielle, Blida',
        'nif' => '099916000999999',
        'rc' => '16B0999999',
        'nis' => null,
    ]);
    $this->contact = Contact::factory()->for($this->company)->create([
        'first_name' => 'Samia', 'last_name' => 'Haddad', 'job_title' => 'DG',
    ]);
});

function snapshotDraft(Company $company, ?Contact $contact): Invoice
{
    $invoice = Invoice::factory()->for($company)->create(['contact_id' => $contact?->id]);
    $invoice->lines()->create(['description' => 'Audit', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '50000']);

    return $invoice->fresh();
}

it('freezes the client details at issuance', function () {
    $invoice = snapshotDraft($this->company, $this->contact);

    app(IssueInvoice::class)->handle($invoice);

    expect($invoice->fresh()->client_snapshot)->toBe([
        'legal_name' => 'Numidia Pharma SPA',
        'address' => 'Zone industrielle, Blida',
        'nif' => '099916000999999',
        'rc' => '16B0999999',
        'nis' => null,
        'contact_name' => 'Samia Haddad',
        'contact_job_title' => 'DG',
    ]);
});

it('encrypts the snapshot in the database', function () {
    $invoice = snapshotDraft($this->company, $this->contact);
    app(IssueInvoice::class)->handle($invoice);

    $raw = DB::table('invoices')->where('id', $invoice->id)->value('client_snapshot');

    expect($raw)->not->toContain('099916000999999')->not->toContain('Haddad');
});

it('has no snapshot while the invoice is a draft', function () {
    expect(snapshotDraft($this->company, $this->contact)->client_snapshot)->toBeNull();
});

it('refuses to change the snapshot of an issued invoice', function () {
    $invoice = snapshotDraft($this->company, $this->contact);
    app(IssueInvoice::class)->handle($invoice);

    $invoice->fresh()->forceFill(['client_snapshot' => ['legal_name' => 'Autre']])->save();
})->throws(LockedDocumentException::class);

it('keeps the original client in the PDF after the contact and company change', function () {
    $invoice = snapshotDraft($this->company, $this->contact);
    app(IssueInvoice::class)->handle($invoice);

    $this->contact->update(['first_name' => null, 'last_name' => 'Contact anonymisé', 'job_title' => null]);
    $this->company->update(['legal_name' => 'Nouveau nom SARL']);

    $html = app(InvoicePdf::class)->html($invoice->fresh());

    expect($html)->toContain('Numidia Pharma SPA')
        ->toContain('Samia Haddad, DG')
        ->not->toContain('Nouveau nom SARL')
        ->not->toContain('Contact anonymisé');
});

it('carries the invoice snapshot over to the credit note', function () {
    $invoice = snapshotDraft($this->company, $this->contact);
    app(IssueInvoice::class)->handle($invoice);
    $creditNote = app(IssueCreditNote::class)->handle($invoice->fresh(), '50000', 'Annulation');

    $this->contact->update(['first_name' => null, 'last_name' => 'Contact anonymisé']);

    expect(app(InvoicePdf::class)->creditNoteHtml($creditNote->fresh()))
        ->toContain('Samia Haddad')
        ->not->toContain('Contact anonymisé');
});

it('fills the snapshot of invoices issued before the snapshot existed, without touching the others', function () {
    $old = snapshotDraft($this->company, $this->contact);
    app(IssueInvoice::class)->handle($old);
    DB::table('invoices')->where('id', $old->id)->update(['client_snapshot' => null]);
    $draft = snapshotDraft($this->company, null);

    $this->artisan('folio:snapshot-issued-invoices')
        ->expectsOutputToContain('1 facture(s)')
        ->assertSuccessful();

    expect($old->fresh()->client_snapshot['contact_name'])->toBe('Samia Haddad')
        ->and($old->fresh()->number)->toBe('FAC-2026-001')
        ->and($draft->fresh()->client_snapshot)->toBeNull();

    $this->artisan('folio:snapshot-issued-invoices')->expectsOutputToContain('0 facture(s)');
});
