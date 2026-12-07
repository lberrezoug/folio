<?php

use App\Actions\Billing\CreateBalanceInvoice;
use App\Actions\Billing\CreateDepositInvoice;
use App\Actions\Billing\IssueCreditNote;
use App\Actions\Billing\IssueInvoice;
use App\Enums\ServiceUnit;
use App\Models\Company;
use App\Models\Contact;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Pdf\InvoicePdf;
use App\Settings\IdentitySettings;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));

    $identity = app(IdentitySettings::class);
    $identity->first_name = 'Karim';
    $identity->last_name = 'Benali';
    $identity->activity = 'Organisation d\'événements d\'entreprise';
    $identity->address = '12 rue Didouche Mourad, Alger';
    $identity->phone = '0550 00 00 00';
    $identity->email = 'contact@example.dz';
    $identity->website = 'example.dz';
    $identity->ae_card_number = 'AE-16-000123';
    $identity->nif = '000016000123456';
    $identity->bank_name = 'BNA';
    $identity->rib = '00100123000012345678';
    $identity->primary_color = '#0f766e';
    $identity->save();

    $this->company = Company::factory()->create([
        'legal_name' => 'Numidia Pharma SPA',
        'address' => 'Zone industrielle, Blida',
        'nif' => '099916000999999',
        'rc' => '16B0999999',
    ]);
    $contact = Contact::factory()->for($this->company)->create(['first_name' => 'Samia', 'last_name' => 'Haddad', 'job_title' => 'DG']);

    $this->quote = SalesDocument::factory()->for($this->company)
        ->hasLines(1, ['description' => 'Diagnostic du SI', 'quantity' => '1', 'unit' => ServiceUnit::Flat, 'unit_price' => '200000'])
        ->accepted()
        ->create(['contact_id' => $contact->id, 'subject' => 'Diagnostic du système d\'information']);
    $this->quote->forceFill(['number' => 'DEV-2026-007'])->saveQuietly();
});

function issuedInvoiceNumbered(Company $company, string $total, string $number): Invoice
{
    $invoice = Invoice::factory()->for($company)->issued()->create(['total' => $total]);
    $invoice->forceFill(['number' => $number])->saveQuietly();

    return $invoice;
}

it('reproduces each mention of the commercial kit invoice', function () {
    $deposit = app(CreateDepositInvoice::class)->handle($this->quote);
    app(IssueInvoice::class)->handle($deposit);
    $balance = app(CreateBalanceInvoice::class)->handle($this->quote);
    app(IssueInvoice::class)->handle($balance);

    $html = app(InvoicePdf::class)->html($balance->fresh(), DocumentLayout::factory()->make());

    expect($html)
        ->toContain('Karim BENALI')->not->toContain('Auto-entrepreneur</div>')
        ->toContain('Organisation d&#039;événements d&#039;entreprise')
        ->toContain('12 rue Didouche Mourad, Alger · 0550 00 00 00 · contact@example.dz · example.dz')
        ->toContain('Carte auto-entrepreneur n° AE-16-000123 · NIF 000016000123456')
        ->toContain('FACTURE N° FAC-2026-002')
        ->toContain('Date : 15/06/2026')
        ->toContain('Réf. devis : DEV-2026-007')
        ->toContain('Échéance : 15/07/2026')
        ->toContain('Client : Numidia Pharma SPA')
        ->toContain('Zone industrielle, Blida')
        ->toContain('NIF 099916000999999 · RC 16B0999999')
        ->toContain(e('À l\'attention de : Samia Haddad, DG'))
        ->toContain('<th>Désignation</th>')
        ->toContain('Diagnostic du SI')
        ->toContain('Déduction acompte FAC-2026-001')
        ->toContain("-80\u{202F}000,00")
        ->toContain("NET À PAYER : 120\u{202F}000,00 DA")
        ->toContain(e('TVA non applicable — auto-entrepreneur soumis à l\'IFU'))
        ->toContain('Arrêtée la présente facture à la somme de : cent vingt mille dinars algériens.')
        ->toContain('Règlement par virement avant le 15/07/2026 :')
        ->toContain('Titulaire : Karim BENALI · Banque : BNA · RIB : 00100123000012345678')
        ->toContain(e('Merci d\'indiquer FAC-2026-002 dans le libellé du virement.'))
        ->toContain(e('En cas de retard, l\'article 7 des conditions générales s\'applique.'))
        ->toContain('#0f766e');
});

it('renders the deposit invoice payable on receipt', function () {
    $deposit = app(CreateDepositInvoice::class)->handle($this->quote);
    app(IssueInvoice::class)->handle($deposit);

    expect(app(InvoicePdf::class)->html($deposit->fresh(), DocumentLayout::factory()->make()))
        ->toContain('Acompte de 40 % sur devis DEV-2026-007 — Diagnostic du système d&#039;information')
        ->toContain('Échéance : à réception')
        ->toContain('Règlement par virement à réception :');
});

it('flags a draft without number or transfer reference', function () {
    $draft = Invoice::factory()->for($this->company)->create();

    expect(app(InvoicePdf::class)->html($draft))
        ->toContain('FACTURE N° BROUILLON')
        ->toContain('Brouillon — sans valeur')
        ->not->toContain(e('Merci d\'indiquer'));
});

it('titles the partial credit note and recalls the invoice, negative amount', function () {
    $invoice = issuedInvoiceNumbered($this->company, '200000.00', 'FAC-2026-004');

    $creditNote = app(IssueCreditNote::class)->handle($invoice, '50000', 'Une journée non réalisée');

    expect(app(InvoicePdf::class)->creditNoteHtml($creditNote, DocumentLayout::factory()->make()))
        ->toContain('AVOIR N° AV-2026-001')
        ->toContain('Date : 15/06/2026')
        ->toContain('annulant partiellement la facture FAC-2026-004')
        ->toContain('Client : Numidia Pharma SPA')
        ->toContain('Motif : Une journée non réalisée')
        ->toContain("-50\u{202F}000,00")
        ->toContain(e("MONTANT DE L'AVOIR : -50\u{202F}000,00 DA"))
        ->toContain(e('TVA non applicable — auto-entrepreneur soumis à l\'IFU'))
        ->toContain('Arrêté le présent avoir à la somme de : cinquante mille dinars algériens.');
});

it('says "totally" for a credit note equal to the invoice total', function () {
    $invoice = issuedInvoiceNumbered($this->company, '200000.00', 'FAC-2026-004');

    $creditNote = app(IssueCreditNote::class)->handle($invoice, '200000', 'Facture émise par erreur');

    expect(app(InvoicePdf::class)->creditNoteHtml($creditNote))->toContain('annulant totalement la facture FAC-2026-004');
});

it('escapes the entered text', function () {
    $invoice = Invoice::factory()->for($this->company)->create(['subject' => '<script>alert(1)</script>']);

    expect(app(InvoicePdf::class)->html($invoice))
        ->not->toContain('<script>alert(1)</script>')
        ->toContain('&lt;script&gt;');
});

it('produces PDFs and file names derived from the number', function () {
    $invoice = issuedInvoiceNumbered($this->company, '1000.00', 'FAC-2026-009');
    $creditNote = app(IssueCreditNote::class)->handle($invoice, '100', 'Remise');
    $pdf = app(InvoicePdf::class);

    expect($pdf->render($invoice))->toStartWith('%PDF-')
        ->and($pdf->renderCreditNote($creditNote))->toStartWith('%PDF-')
        ->and($pdf->filename($invoice))->toBe('FAC-2026-009.pdf')
        ->and($pdf->creditNoteFilename($creditNote))->toBe('AV-2026-001.pdf')
        ->and($pdf->filename(Invoice::factory()->create()))->toMatch('/^facture-brouillon-\d+\.pdf$/');
});
