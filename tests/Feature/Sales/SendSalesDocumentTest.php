<?php

use App\Actions\Sales\SendSalesDocument;
use App\Enums\SalesDocumentStatus;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Mail\SalesDocumentMail;
use App\Models\Company;
use App\Models\Contact;
use App\Models\SalesDocument;
use App\Models\Template;
use App\Models\User;
use App\Settings\DocumentSettings;
use App\Settings\IdentitySettings;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));

    $identity = app(IdentitySettings::class);
    $identity->first_name = 'Karim';
    $identity->last_name = 'Benali';
    $identity->email = 'contact@example.dz';
    $identity->save();

    $this->artisan('folio:templates:import');

    $company = Company::factory()->create(['legal_name' => 'Numidia Pharma SPA']);
    $contact = Contact::factory()->for($company)->create(['first_name' => 'Samia', 'last_name' => 'Haddad', 'email' => 'samia@numidia.dz']);
    $this->quote = SalesDocument::factory()->for($company)
        ->hasLines(1, ['quantity' => '1', 'unit_price' => '250000'])
        ->create(['contact_id' => $contact->id, 'subject' => 'Diagnostic du SI']);
});

it('offers the template\'s subject and text, variables replaced', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ViewQuote::class, ['record' => $this->quote->id])
        ->mountAction('send')
        ->assertActionDataSet([
            'to' => 'samia@numidia.dz',
            'subject' => 'Proposition — Diagnostic du SI',
        ])
        ->assertActionDataSet(fn (array $data): bool => str_starts_with($data['body'], 'Bonjour Samia,')
            // Draft: the number does not exist yet, the variable is filled in at sending.
            && str_contains($data['body'], '{{ devis.libelle }}')
            && str_contains($data['body'], "250\u{202F}000,00 DA")
            && str_contains($data['body'], 'Karim Benali'));
});

it('issues the draft, queues the email with the PDF and records the sending', function () {
    Mail::fake();
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ViewQuote::class, ['record' => $this->quote->id])
        ->callAction('send', data: [
            'to' => 'samia@numidia.dz',
            'subject' => 'Proposition — Diagnostic du SI',
            'body' => "Bonjour Samia,\nVoici {{ devis.libelle }}.",
        ])
        ->assertHasNoActionErrors()
        ->assertNotified();

    $quote = $this->quote->fresh();

    expect($quote->number)->toBe('DEV-2026-001')
        ->and($quote->status)->toBe(SalesDocumentStatus::Sent)
        ->and($quote->sent_at)->not->toBeNull();

    Mail::assertQueued(SalesDocumentMail::class, function (SalesDocumentMail $mail): bool {
        $attachments = $mail->attachments();

        return $mail->hasTo('samia@numidia.dz')
            && $mail->hasReplyTo('contact@example.dz')
            && $mail->subject === 'Proposition — Diagnostic du SI'
            && $mail->body === "Bonjour Samia,\nVoici le devis DEV-2026-001."
            && count($attachments) === 2
            && $attachments[0]->as === 'DEV-2026-001.pdf'
            && $attachments[1]->as === 'CGP-v1.pdf';
    });
});

it('refuses a text that calls a PHP function, without issuing or sending', function () {
    Mail::fake();
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ViewQuote::class, ['record' => $this->quote->id])
        ->callAction('send', data: [
            'to' => 'samia@numidia.dz',
            'subject' => 'Proposition',
            'body' => "{{ system('id') }}",
        ])
        ->assertNotified();

    Mail::assertNothingQueued();
    expect($this->quote->fresh()->number)->toBeNull();
});

it('clearly reports the missing envoi-devis template', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    Template::where('key', 'envoi-devis')->delete();

    Livewire::test(ViewQuote::class, ['record' => $this->quote->id])
        ->mountAction('send')
        ->assertNotified();
});

it('encrypts the queued job: neither the address nor the text in clear in the jobs table', function () {
    config(['queue.default' => 'database']);

    Mail::to('samia@numidia.dz')->queue(new SalesDocumentMail($this->quote, 'Objet', 'Texte confidentiel'));

    $payload = (string) DB::table('jobs')->value('payload');

    expect($payload)->not->toBe('')
        ->not->toContain('samia@numidia.dz')
        ->not->toContain('Texte confidentiel');
});

it('renders the email text escaped, line by line', function () {
    $mail = new SalesDocumentMail($this->quote, 'Objet', "Bonjour,\n<b>gras</b>");

    expect($mail->render())
        ->toContain('Bonjour,')
        ->toContain('&lt;b&gt;gras&lt;/b&gt;')
        ->not->toContain('<b>gras</b>');
});

it('refuses an invalid address', function () {
    Mail::fake();
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ViewQuote::class, ['record' => $this->quote->id])
        ->callAction('send', data: ['to' => 'pas-une-adresse', 'subject' => 'x', 'body' => 'x'])
        ->assertHasActionErrors(['to']);

    Mail::assertNothingQueued();
    expect($this->quote->fresh()->number)->toBeNull();
});

it('does not offer sending an accepted quote', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $accepted = SalesDocument::factory()->accepted()->create();
    Livewire::test(ViewQuote::class, ['record' => $accepted->id])->assertActionHidden('send');
});

it('attaches the owner\'s own general terms instead of the template, frozen at the first sending', function () {
    Mail::fake();
    Storage::fake('local');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    Storage::disk('local')->put('terms/mine.pdf', '%PDF-1.4 mes conditions');
    $settings = app(DocumentSettings::class);
    $settings->terms_file_path = 'terms/mine.pdf';
    $settings->save();

    app(SendSalesDocument::class)->handle($this->quote, 'samia@numidia.dz', 'Devis', 'Bonjour');

    $quote = $this->quote->fresh();
    $copy = (string) $quote->terms_file_path;
    Storage::disk('local')->put('terms/mine.pdf', '%PDF-1.4 nouvelles conditions');

    expect($quote->terms_template_version_id)->toBeNull()
        ->and($copy)->toStartWith('terms/')->not->toBe('terms/mine.pdf')
        ->and(Storage::disk('local')->get($copy))->toBe('%PDF-1.4 mes conditions');

    Mail::assertQueued(SalesDocumentMail::class, fn (SalesDocumentMail $mail): bool => count($mail->attachments()) === 2
        && $mail->attachments()[1]->as === 'conditions-generales.pdf');
});
