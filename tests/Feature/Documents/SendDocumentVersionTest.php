<?php

use App\Actions\Documents\FinalizeDocument;
use App\Actions\Documents\SendDocumentVersion;
use App\Exceptions\DocumentException;
use App\Filament\Resources\Documents\Pages\ViewDocument;
use App\Mail\DocumentMail;
use App\Models\Contact;
use App\Models\DocumentVersion;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('local');
    Mail::fake();
    $this->artisan('folio:templates:import')->assertSuccessful();
});

function finalizedVersion(): DocumentVersion
{
    return app(FinalizeDocument::class)->handle(proposalReadyDocument());
}

it('proposes an e-mail drawn from the proposal sending template', function () {
    $version = finalizedVersion();
    $contact = Contact::factory()->create(['company_id' => $version->document->company_id, 'email' => 'karim@atlas.dz']);
    $version->document->quote->update(['contact_id' => $contact->id]);

    $defaults = app(SendDocumentVersion::class)->defaults($version->fresh());

    expect($defaults['to'])->toBe('karim@atlas.dz')
        ->and($defaults['subject'])->toContain('Proposition')
        ->and($defaults['body'])->toContain('DEV-2026-014')
        ->and($defaults['body'])->not->toContain('<p>');
});

it('queues the e-mail with the proposal and the quote as attachments', function () {
    $version = finalizedVersion();

    app(SendDocumentVersion::class)->handle($version, 'client@atlas.dz', 'Proposition — {{ devis.objet }}', "Bonjour,\nVoici la proposition {{ devis.numero }}.");

    Mail::assertQueued(DocumentMail::class, function (DocumentMail $mail) use ($version): bool {
        $names = array_map(fn ($attachment) => $attachment->as, $mail->attachments());

        return $mail->hasTo('client@atlas.dz')
            && $mail->subject === 'Proposition — Remise à niveau'
            && str_contains($mail->body, 'Voici la proposition DEV-2026-014.')
            && $mail->versionId === $version->id
            && $names[0] === 'Proposition-DEV-2026-014-v1.pdf'
            && count($names) === 2
            && str_ends_with((string) $names[1], '.pdf');
    });

    expect($version->fresh()->sent_to)->toBe('client@atlas.dz')
        ->and($version->fresh()->sent_at)->not->toBeNull();
});

it('attaches exactly the finalised file', function () {
    $version = finalizedVersion();
    app(SendDocumentVersion::class)->handle($version, 'client@atlas.dz', 'Objet', 'Corps');

    Mail::assertQueued(DocumentMail::class, function (DocumentMail $mail) use ($version): bool {
        $attachment = $mail->attachments()[0];
        $data = null;
        $attachment->attachWith(
            function (string $path) use (&$data): void {
                $data = file_get_contents($path);
            },
            function (Closure $resolver) use (&$data): void {
                $data = $resolver();
            },
        );

        return hash('sha256', (string) $data) === $version->pdf_sha256;
    });
});

it('refuses to send if the quote total changed since finalisation', function () {
    $version = finalizedVersion();
    $version->document->quote->forceFill(['total' => '300000.00'])->saveQuietly();

    expect(fn () => app(SendDocumentVersion::class)->handle($version->fresh(), 'client@atlas.dz', 'Objet', 'Corps'))
        ->toThrow(DocumentException::class, 'devis a changé');
    Mail::assertNothingQueued();
    expect($version->fresh()->sent_at)->toBeNull();
});

it('refuses to send if the file was tampered with', function () {
    $version = finalizedVersion();
    Storage::disk('local')->put($version->pdf_path, '%PDF-1.4 altéré');

    expect(fn () => app(SendDocumentVersion::class)->handle($version, 'client@atlas.dz', 'Objet', 'Corps'))
        ->toThrow(DocumentException::class);
    Mail::assertNothingQueued();
});

it('refuses to send an e-mail that still contains fields to complete', function () {
    $version = finalizedVersion();

    expect(fn () => app(SendDocumentVersion::class)->handle($version, 'client@atlas.dz', 'Proposition — [titre]', 'Bonjour [Prénom],'))
        ->toThrow(DocumentException::class, 'e-mail');
    Mail::assertNothingQueued();
});

it('refuses to send an old version', function () {
    $version = finalizedVersion();
    DocumentVersion::factory()->create(['document_id' => $version->document_id, 'version' => 2]);

    expect(fn () => app(SendDocumentVersion::class)->handle($version, 'client@atlas.dz', 'Objet', 'Corps'))
        ->toThrow(DocumentException::class, 'dernière version');
});

it('cancels the send trace if the e-mail fails', function () {
    $version = finalizedVersion();
    $version->forceFill(['sent_at' => now(), 'sent_to' => 'client@atlas.dz'])->save();

    (new DocumentMail($version, 'Objet', 'Corps'))->failed(new RuntimeException('SMTP'));

    expect($version->fresh()->sent_at)->toBeNull()
        ->and($version->fresh()->sent_to)->toBeNull();
});

it('does not crash on a queued e-mail without a version identifier', function () {
    $version = finalizedVersion();
    $mail = new DocumentMail($version, 'Objet', 'Corps');
    $mail->versionId = null;

    expect(fn () => $mail->failed(new RuntimeException('SMTP')))->not->toThrow(Throwable::class)
        ->and($version->fresh()->sent_at)->toBeNull();
});

it('sends from the finalised document page', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $version = finalizedVersion();

    Livewire::test(ViewDocument::class, ['record' => $version->document->getRouteKey()])
        ->assertActionVisible('send')
        ->callAction('send', ['to' => 'client@atlas.dz', 'subject' => 'Votre proposition', 'body' => 'Bonjour, voici la proposition.'])
        ->assertHasNoActionErrors()
        ->assertNotified('Proposition envoyée à client@atlas.dz');

    Mail::assertQueued(DocumentMail::class);
});

it('shows the send refusal without a server error', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $version = finalizedVersion();

    Livewire::test(ViewDocument::class, ['record' => $version->document->getRouteKey()])
        ->callAction('send', ['to' => 'client@atlas.dz', 'subject' => 'Objet', 'body' => 'Bonjour [Prénom],'])
        ->assertNotified('L\'e-mail contient encore 1 champ [...] à compléter.');

    Mail::assertNothingQueued();
});
