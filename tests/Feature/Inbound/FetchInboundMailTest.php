<?php

use App\Actions\Inbound\ProcessInboundMessage;
use App\Enums\InboundRequestStatus;
use App\Enums\InboundSource;
use App\Models\InboundRequest;
use App\Settings\InboundMailSettings;
use App\Support\Inbound\ImapInboundMailbox;
use App\Support\Inbound\InboundMailbox;
use DirectoryTree\ImapEngine\Testing\FakeFolder;
use DirectoryTree\ImapEngine\Testing\FakeMailbox;
use DirectoryTree\ImapEngine\Testing\FakeMessage;

function inboundRaw(string $messageId, string $from, string $subject, string $body, array $extraHeaders = [], string $contentType = 'text/plain; charset=utf-8'): string
{
    $headers = array_merge([
        "Message-ID: <{$messageId}>",
        "From: {$from}",
        'To: folio@example.dz',
        "Subject: {$subject}",
        'Date: Tue, 25 Nov 2026 10:00:00 +0100',
        'MIME-Version: 1.0',
        "Content-Type: {$contentType}",
    ], $extraHeaders);

    return implode("\r\n", $headers)."\r\n\r\n".str_replace("\n", "\r\n", $body);
}

/**
 * @param  list<FakeMessage>  $messages
 */
function inboundFakeMailbox(array $messages): array
{
    $folder = new FakeFolder('INBOX', messages: $messages);
    $mailbox = new FakeMailbox(folders: [$folder, new FakeFolder('Folio-Traite')]);
    app()->instance(InboundMailbox::class, new ImapInboundMailbox($mailbox, 'INBOX', 'Folio-Traite'));

    return $messages;
}

function inboundEnable(): void
{
    app(InboundMailSettings::class)->fill([
        'enabled' => true,
        'use_smtp_account' => false,
        'host' => 'mail.example.dz',
        'username' => 'folio@example.dz',
        'password' => 'secret-imap',
    ])->save();
}

it('fetches nothing until fetching is enabled', function () {
    $messages = inboundFakeMailbox([new FakeMessage(1, contents: inboundRaw('a@x', 'x@client.dz', 'Devis', 'Bonjour'))]);

    $this->artisan('folio:inbound:fetch')->assertSuccessful();

    expect(InboundRequest::query()->count())->toBe(0)
        ->and($messages[0]->isSeen())->toBeFalse();
});

it('fetches the form and direct emails, then files them', function () {
    inboundEnable();
    $messages = inboundFakeMailbox([
        new FakeMessage(1, contents: inboundRaw('form-1@site', 'Site <contact@example.dz>', 'Demande de contact depuis example.dz',
            "FOLIO-FORM v1\nNom: Nadia K.\nE-mail: nadia@exemple.dz\nTéléphone:\nÉchéance:\nBesoin:\nUn audit.", ['Reply-To: nadia@exemple.dz'])),
        new FakeMessage(2, contents: inboundRaw('direct-1@client', 'Karim <karim@client.dz>', 'Question', '<style>p{color:red}</style><p>Bonjour,<br>une question</p><script>alert(1)</script>', [], 'text/html; charset=utf-8')),
    ]);

    $this->artisan('folio:inbound:fetch')->assertSuccessful();
    $this->artisan('folio:inbound:fetch')->assertSuccessful();

    $requests = InboundRequest::query()->orderBy('id')->get();
    expect($requests)->toHaveCount(2)
        ->and($requests[0]->source)->toBe(InboundSource::Form)
        ->and($requests[0]->from_email)->toBe('nadia@exemple.dz')
        ->and($requests[1]->source)->toBe(InboundSource::Email)
        ->and($requests[1]->from_email)->toBe('karim@client.dz')
        ->and($requests[1]->from_name)->toBe('Karim')
        ->and($requests[1]->body)->toBe("Bonjour,\nune question")
        ->and($requests[1]->status)->toBe(InboundRequestStatus::New)
        ->and($messages[0]->isSeen())->toBeTrue()
        ->and($messages[1]->isSeen())->toBeTrue();
});

it('reads a form sent as an HTML table', function () {
    inboundEnable();
    inboundFakeMailbox([new FakeMessage(1, contents: inboundRaw('html-form@site', 'Site <contact@site.dz>', 'Demande de contact',
        '<table><tr><th>Nom</th><td>Leila B.</td></tr><tr><th>Adresse e-mail</th><td>leila@exemple.dz</td></tr><tr><th>Votre besoin</th><td>Un audit<br>rapide</td></tr></table>',
        ['Reply-To: leila@exemple.dz'], 'text/html; charset=utf-8'))]);

    $this->artisan('folio:inbound:fetch')->assertSuccessful();

    $request = InboundRequest::query()->sole();
    expect($request->source)->toBe(InboundSource::Form)
        ->and($request->from_name)->toBe('Leila B.')
        ->and($request->from_email)->toBe('leila@exemple.dz')
        ->and($request->body)->toBe("Un audit\nrapide");
});

it('sets aside an oversized message without reading it', function () {
    inboundEnable();
    $messages = inboundFakeMailbox([new FakeMessage(1, contents: inboundRaw('big@x', 'x@client.dz', 'Gros', 'x'), size: 3 * 1024 * 1024)]);

    $this->artisan('folio:inbound:fetch')->assertSuccessful();

    expect(InboundRequest::query()->count())->toBe(0)
        ->and($messages[0]->isSeen())->toBeTrue();
});

it('sets aside a message that failed after 3 attempts', function () {
    inboundEnable();
    $messages = inboundFakeMailbox([new FakeMessage(1, contents: inboundRaw('poison@x', 'x@client.dz', 'Poison', 'x'))]);
    app()->instance(ProcessInboundMessage::class, Mockery::mock(ProcessInboundMessage::class, function ($mock): void {
        $mock->shouldReceive('handle')->andThrow(new RuntimeException('boom'));
    }));

    $this->artisan('folio:inbound:fetch')->assertSuccessful();
    $this->artisan('folio:inbound:fetch')->assertSuccessful();
    expect($messages[0]->isSeen())->toBeFalse();

    $this->artisan('folio:inbound:fetch')->assertSuccessful();
    expect($messages[0]->isSeen())->toBeTrue();
});

it('automatically files copies of its own sent emails', function () {
    inboundEnable();
    inboundFakeMailbox([new FakeMessage(1, contents: inboundRaw('own@folio', 'folio@example.dz', 'Devis DEV-2026-001', 'Copie'))]);

    $this->artisan('folio:inbound:fetch')->assertSuccessful();

    expect(InboundRequest::query()->sole()->status)->toBe(InboundRequestStatus::Automatic);
});

it('reads the real Grav form email (HTML, quoted-printable, value under the label)', function () {
    inboundEnable();
    inboundFakeMailbox([new FakeMessage(1, contents: (string) file_get_contents(base_path('tests/Fixtures/inbound/grav-contact-form.eml')))]);

    $this->artisan('folio:inbound:fetch')->assertSuccessful();

    $request = InboundRequest::query()->sole();
    expect($request->source)->toBe(InboundSource::Form)
        ->and($request->status)->toBe(InboundRequestStatus::New)
        ->and($request->from_name)->toBe("Jean d'Ormesson")
        ->and($request->from_email)->toBe('jean.test@example.com')
        ->and($request->phone)->toBe('+213 555 00 00 00')
        ->and($request->deadline)->toBe('Dans les prochaines semaines')
        ->and($request->subject)->toBe('Demande de contact depuis example.dz')
        ->and($request->body)->toBe("Bonjour,\nbesoin d'un audit & d'une sauvegarde.");
});
