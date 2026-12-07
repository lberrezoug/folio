<?php

use App\Enums\ServiceUnit;
use App\Models\Company;
use App\Models\Contact;
use App\Models\DocumentLayout;
use App\Models\SalesDocument;
use App\Pdf\SalesDocumentPdf;
use App\Settings\IdentitySettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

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

    $company = Company::factory()->create([
        'legal_name' => 'Numidia Pharma SPA',
        'address' => 'Zone industrielle, Blida',
        'nif' => '099916000999999',
        'rc' => '16B0999999',
    ]);
    $contact = Contact::factory()->for($company)->create(['first_name' => 'Samia', 'last_name' => 'Haddad', 'job_title' => 'DG']);

    $this->quote = SalesDocument::factory()->for($company)->create([
        'contact_id' => $contact->id,
        'subject' => 'Diagnostic du système d\'information',
        'payment_terms' => "Acompte de 40 % à la commande, solde à la réception\nPaiement à 30 jours date de facture, par virement",
    ]);
    $this->quote->lines()->create(['description' => 'Diagnostic du SI', 'quantity' => '1', 'unit' => ServiceUnit::Flat, 'unit_price' => '250000']);
    $this->quote->lines()->create(['description' => 'Accompagnement', 'quantity' => '2.5', 'unit' => ServiceUnit::Day, 'unit_price' => '80000']);
    $this->quote->forceFill([
        'number' => 'DEV-2026-007',
        'status' => 'sent',
        'issued_on' => '2026-06-15',
        'valid_until' => '2026-07-15',
    ])->save();
});

it('reproduces every line of the sales kit quote', function () {
    // The kit texts are checked under the Variant 1 look (single-line contact details).
    $html = app(SalesDocumentPdf::class)->html($this->quote->fresh(), DocumentLayout::factory()->make());

    expect($html)
        ->toContain('Karim BENALI')->not->toContain('Auto-entrepreneur</div>')
        ->toContain('Organisation d&#039;événements d&#039;entreprise')
        ->toContain('12 rue Didouche Mourad, Alger · 0550 00 00 00 · contact@example.dz · example.dz')
        ->toContain('Carte auto-entrepreneur n° AE-16-000123 · NIF 000016000123456')
        ->toContain('DEVIS N° DEV-2026-007')
        ->toContain('Date : 15/06/2026')
        ->toContain(e('Valable jusqu\'au : 15/07/2026'))
        ->toContain('Client : Numidia Pharma SPA')
        ->toContain('Zone industrielle, Blida')
        ->toContain('NIF 099916000999999 · RC 16B0999999')
        ->toContain(e('À l\'attention de : Samia Haddad, DG'))
        ->toContain('Objet : Diagnostic du système d&#039;information')
        ->toContain('<th>Désignation</th>')
        ->toContain('>P.U.</th>')
        ->toContain('>Total</th>')->not->toContain('(DA)')
        ->toContain('Accompagnement')
        ->toContain('2,5')
        ->toContain('jour')
        ->toContain("80\u{202F}000,00")
        ->toContain("200\u{202F}000,00")
        ->toContain("TOTAL : 450\u{202F}000,00 DA")
        ->toContain(e('TVA non applicable — auto-entrepreneur soumis à l\'IFU'))
        ->toContain('Arrêté le présent devis à la somme de : quatre cent cinquante mille dinars algériens.')
        ->toContain('Conditions de règlement :')
        ->toContain('Acompte de 40 % à la commande, solde à la réception')
        ->toContain('Règlement par virement bancaire · Banque : BNA · RIB : 00100123000012345678')
        ->toContain('Bon pour accord, date, nom, signature et cachet du client :')
        ->toContain('#0f766e');
});

it('titles the proforma and states it has no accounting value', function () {
    $proforma = SalesDocument::factory()->proforma()->issued()->create(['number' => 'PRO-2026-001']);

    expect(app(SalesDocumentPdf::class)->html($proforma))
        ->toContain('FACTURE PROFORMA N° PRO-2026-001')
        ->toContain('Document sans valeur comptable')
        ->toContain('Arrêtée la présente facture proforma à la somme de : zéro dinar algérien.')
        ->not->toContain('Bon pour accord');
});

it('flags a draft', function () {
    $draft = SalesDocument::factory()->create();

    expect(app(SalesDocumentPdf::class)->html($draft))
        ->toContain('DEVIS N° BROUILLON')
        ->toContain('Brouillon — sans valeur');
});

it('embeds the PNG or JPG logo as a data URI, never another format', function () {
    Storage::fake('local');
    $identity = app(IdentitySettings::class);

    $identity->logo_path = UploadedFile::fake()->image('logo.png', 120, 40)->store('logos', 'local');
    $identity->save();
    expect(app(SalesDocumentPdf::class)->html($this->quote))->toContain('src="data:image/png;base64,');

    Storage::disk('local')->put('logos/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><image href="file:///etc/passwd"/></svg>');
    $identity->logo_path = 'logos/logo.svg';
    $identity->save();
    expect(app(SalesDocumentPdf::class)->html($this->quote))->not->toContain('<img');
});

it('escapes the entered text', function () {
    $this->quote->forceFill(['subject' => '<script>alert(1)</script>'])->saveQuietly();

    expect(app(SalesDocumentPdf::class)->html($this->quote))
        ->not->toContain('<script>alert(1)</script>')
        ->toContain('&lt;script&gt;');
});

it('ignores a primary color that is not a hexadecimal code', function () {
    $identity = app(IdentitySettings::class);
    $identity->primary_color = 'red;} body{display:none';
    $identity->save();

    expect(app(SalesDocumentPdf::class)->html($this->quote))->not->toContain('display:none');
});

it('produces a PDF and a file name derived from the number', function () {
    $pdf = app(SalesDocumentPdf::class);

    expect($pdf->render($this->quote))->toStartWith('%PDF-')
        ->and($pdf->filename($this->quote))->toBe('DEV-2026-007.pdf')
        ->and($pdf->filename(SalesDocument::factory()->create()))->toMatch('/^devis-brouillon-\d+\.pdf$/');
});
