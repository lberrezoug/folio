<?php

use App\Actions\Templates\SaveTemplate;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Mail\SalesDocumentMail;
use App\Models\Company;
use App\Models\Contact;
use App\Models\SalesDocument;
use App\Models\Template;
use App\Models\User;
use App\Pdf\TermsPdf;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Mail::fake();
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $this->artisan('folio:templates:import');

    $company = Company::factory()->create();
    $contact = Contact::factory()->for($company)->create(['email' => 'samia@numidia.dz']);
    $this->quote = SalesDocument::factory()->for($company)
        ->hasLines(1, ['quantity' => '1', 'unit_price' => '250000'])
        ->create(['contact_id' => $contact->id, 'subject' => 'Diagnostic du SI']);

    $this->send = fn () => Livewire::test(ViewQuote::class, ['record' => $this->quote->id])
        ->callAction('send', data: ['to' => 'samia@numidia.dz', 'subject' => 'Proposition', 'body' => 'Bonjour']);
});

function editCgp(string $body): void
{
    $cgp = Template::where('key', 'cgp')->where('locale', 'fr')->firstOrFail();
    app(SaveTemplate::class)->handle($cgp, ['name' => $cgp->name, 'subject' => null, 'body' => $body, 'is_active' => true]);
}

it('records the current terms version when sending', function () {
    ($this->send)()->assertNotified();

    $cgp = Template::where('key', 'cgp')->where('locale', 'fr')->firstOrFail();

    expect($this->quote->fresh()->termsVersion->version)->toBe($cgp->version)
        ->and($this->quote->fresh()->termsVersion->template_id)->toBe($cgp->id);
});

it('attaches the quote and the terms to the email', function () {
    ($this->send)();

    Mail::assertQueued(SalesDocumentMail::class, function (SalesDocumentMail $mail): bool {
        $names = array_map(fn ($attachment) => $attachment->as, $mail->attachments());

        return $names === ['DEV-2026-001.pdf', 'CGP-v1.pdf'];
    });
});

it('keeps the already attached version when the template changes before a resend', function () {
    ($this->send)();
    $firstVersion = $this->quote->fresh()->terms_template_version_id;

    editCgp('<p>Nouvelles conditions</p>');
    ($this->send)();

    $quote = $this->quote->fresh();

    expect($quote->terms_template_version_id)->toBe($firstVersion)
        ->and($quote->termsVersion->version)->toBe(1)
        ->and(Template::where('key', 'cgp')->where('locale', 'fr')->value('version'))->toBe(2)
        ->and(app(TermsPdf::class)->html($quote->termsVersion))->not->toContain('Nouvelles conditions')
        ->and(app(TermsPdf::class)->html($quote->termsVersion))->toContain('Conditions générales de prestation');

    $names = Mail::queued(SalesDocumentMail::class)->map(fn (SalesDocumentMail $m) => $m->attachments()[1]->as)->all();
    expect($names)->toBe(['CGP-v1.pdf', 'CGP-v1.pdf']);
});

it('refuses sending without a cgp template, with a clear message', function () {
    Template::where('key', 'cgp')->delete();

    ($this->send)()->assertNotified();

    Mail::assertNothingQueued();
    expect($this->quote->fresh()->number)->toBeNull()
        ->and($this->quote->fresh()->terms_template_version_id)->toBeNull();
});

it('renders the terms PDF: version, sanitized text, no script', function () {
    editCgp('<p onclick="x()">Article unique</p><script>alert(1)</script>');
    $version = Template::where('key', 'cgp')->where('locale', 'fr')->firstOrFail()->versions()->where('version', 2)->firstOrFail();
    $pdf = app(TermsPdf::class);

    expect($pdf->html($version))->toContain('Article unique')
        ->not->toContain('<script')
        ->not->toContain('onclick')
        ->and($pdf->filename($version))->toBe('CGP-v2.pdf')
        ->and($pdf->render($version))->toStartWith('%PDF');
});
