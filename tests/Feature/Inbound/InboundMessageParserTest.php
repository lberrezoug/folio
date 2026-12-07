<?php

use App\Enums\InboundSource;
use App\Support\Inbound\InboundMessage;
use App\Support\Inbound\InboundMessageParser;
use Carbon\CarbonImmutable;

/**
 * @param  array<string, string>  $headers
 */
function inboundMessage(string $text, array $headers = [], string $from = 'contact@example.dz', ?string $replyTo = null, string $subject = 'Demande de contact depuis example.dz', string $fromName = ''): InboundMessage
{
    return new InboundMessage(
        messageId: '<'.md5($text.$from.$subject).'@example>',
        fromEmail: $from,
        fromName: $fromName,
        replyToEmail: $replyTo,
        subject: $subject,
        text: $text,
        receivedAt: CarbonImmutable::parse('2026-11-25 10:00'),
        headers: $headers,
    );
}

/**
 * @param  list<array{name: string, sender?: string|null, subject?: string|null, labels?: string|null}>  $sources
 */
function inboundParser(array $sources = []): InboundMessageParser
{
    return new InboundMessageParser(ownAddresses: ['folio@example.dz'], sources: $sources);
}

it('reads the site form in the FOLIO-FORM v1 format', function () {
    $parsed = inboundParser()->parse(inboundMessage(<<<'TXT'
        FOLIO-FORM v1
        Nom: Amina O'Brien
        E-mail: amina@entreprise.dz
        Téléphone: 0550 12 34 56
        Échéance: Dans le mois
        Besoin:
        Audit de sécurité & plan d'action.
        Deuxième ligne.
        TXT, replyTo: 'amina@entreprise.dz'));

    expect($parsed->source)->toBe(InboundSource::Form)
        ->and($parsed->automatic)->toBeFalse()
        ->and($parsed->name)->toBe("Amina O'Brien")
        ->and($parsed->email)->toBe('amina@entreprise.dz')
        ->and($parsed->phone)->toBe('0550 12 34 56')
        ->and($parsed->deadline)->toBe('Dans le mois')
        ->and($parsed->body)->toBe("Audit de sécurité & plan d'action.\nDeuxième ligne.");
});

it('uses the Reply-To if the form\'s email is invalid', function () {
    $parsed = inboundParser()->parse(inboundMessage("FOLIO-FORM v1\nNom: X\nE-mail: pas-une-adresse\nTéléphone:\nÉchéance:\nBesoin:\nBonjour", replyTo: 'vrai@exemple.dz'));

    expect($parsed->email)->toBe('vrai@exemple.dz')
        ->and($parsed->phone)->toBeNull()
        ->and($parsed->deadline)->toBeNull();
});

it('reads a direct email (Reply-To, otherwise sender)', function () {
    $direct = inboundParser()->parse(inboundMessage("Bonjour,\nje souhaite un devis.", from: 'karim@client.dz', subject: 'Devis', fromName: 'Karim B.'));
    $withReplyTo = inboundParser()->parse(inboundMessage('Texte', from: 'contact@example.dz', replyTo: 'visiteur@exemple.dz', subject: 'Question'));

    expect($direct->source)->toBe(InboundSource::Email)
        ->and($direct->email)->toBe('karim@client.dz')
        ->and($direct->name)->toBe('Karim B.')
        ->and($direct->subject)->toBe('Devis')
        ->and($direct->body)->toBe("Bonjour,\nje souhaite un devis.")
        ->and($withReplyTo->email)->toBe('visiteur@exemple.dz');
});

it('discards auto-replies, delivery errors and Folio\'s own messages', function (InboundMessage $message) {
    expect(inboundParser()->parse($message)->automatic)->toBeTrue();
})->with([
    'Auto-Submitted' => fn () => inboundMessage('Absent', ['auto-submitted' => 'auto-replied'], from: 'x@client.dz', subject: 'Re: Devis'),
    'X-Autoreply' => fn () => inboundMessage('Absent', ['x-autoreply' => 'yes'], from: 'x@client.dz', subject: 'Re: Devis'),
    'Precedence bulk' => fn () => inboundMessage('Lettre', ['precedence' => 'bulk'], from: 'news@site.dz', subject: 'Newsletter'),
    'objet absence' => fn () => inboundMessage('Je suis absent', from: 'x@client.dz', subject: 'Réponse automatique : Devis'),
    'mailer-daemon' => fn () => inboundMessage('Delivery failed', from: 'MAILER-DAEMON@mail.example.dz', subject: 'Undelivered Mail'),
    'rapport de remise' => fn () => inboundMessage('Report', ['content-type' => 'multipart/report; report-type=delivery-status'], from: 'postmaster@example.dz', subject: 'Échec'),
    'Folio lui-même' => fn () => inboundMessage('Copie', from: 'folio@example.dz', subject: 'Devis DEV-2026-001'),
]);

it('truncates an oversized text and strips control characters', function () {
    $parsed = inboundParser()->parse(inboundMessage(str_repeat('a', 30000)."\x07", from: 'x@client.dz', subject: "Objet\r\navec retour"));

    expect(mb_strlen($parsed->body))->toBe(InboundMessageParser::MAX_BODY)
        ->and($parsed->body)->not->toContain("\x07")
        ->and($parsed->subject)->toBe('Objet avec retour');
});

it('reads any form with the usual labels, with no imposed format', function () {
    $parsed = inboundParser()->parse(inboundMessage(<<<'TXT'
        Nouvelle demande reçue depuis le site :

        Nom : Amina Haddad
        Adresse e-mail : amina@entreprise.dz
        Téléphone : 0550 12 34 56
        Société : Entreprise SARL
        Votre besoin : Audit de sécurité & plan d'action.
        Deuxième ligne du besoin.
        Échéance envisagée : Dans le mois
        Comment nous avez-vous connus ? : LinkedIn
        TXT, from: 'site@hebergeur.dz', replyTo: 'amina@entreprise.dz', subject: 'Nouveau message du site'));

    expect($parsed->source)->toBe(InboundSource::Form)
        ->and($parsed->name)->toBe('Amina Haddad')
        ->and($parsed->email)->toBe('amina@entreprise.dz')
        ->and($parsed->phone)->toBe('0550 12 34 56')
        ->and($parsed->company)->toBe('Entreprise SARL')
        ->and($parsed->deadline)->toBe('Dans le mois')
        ->and($parsed->body)->toBe("Audit de sécurité & plan d'action.\nDeuxième ligne du besoin.\n\nComment nous avez-vous connus ? : LinkedIn");
});

it('joins first and last name, and reads English labels', function () {
    $parsed = inboundParser()->parse(inboundMessage("First name: John\nLast name: Smith\nEmail: john@corp.com\nCompany: Corp Ltd\nMessage: Need a quote", from: 'wordpress@site.com', subject: 'Contact form'));

    expect($parsed->source)->toBe(InboundSource::Form)
        ->and($parsed->name)->toBe('John Smith')
        ->and($parsed->email)->toBe('john@corp.com')
        ->and($parsed->company)->toBe('Corp Ltd')
        ->and($parsed->body)->toBe('Need a quote');
});

it('recognizes a configured source and its own labels', function () {
    $sources = [['name' => 'Site principal', 'sender' => 'contact@example.dz', 'subject' => 'Demande de contact', 'labels' => "Projet = message\nOrganisme = company"]];
    $parsed = inboundParser($sources)->parse(inboundMessage("Projet : Migration cloud\nOrganisme : Ministère X", from: 'contact@example.dz', replyTo: 'agent@ministere.dz', subject: 'Demande de contact depuis le site'));

    expect($parsed->source)->toBe(InboundSource::Form)
        ->and($parsed->sourceName)->toBe('Site principal')
        ->and($parsed->email)->toBe('agent@ministere.dz')
        ->and($parsed->company)->toBe('Ministère X')
        ->and($parsed->body)->toBe('Migration cloud');
});

it('does not mistake a direct email with a signature for a form', function () {
    $parsed = inboundParser()->parse(inboundMessage("Bonjour,\npouvez-vous me rappeler ?\n\nKarim\nTél : 0550 00 00 00\nEmail : karim@client.dz", from: 'karim@client.dz', subject: 'Rappel'));

    expect($parsed->source)->toBe(InboundSource::Email)
        ->and($parsed->body)->toContain('pouvez-vous me rappeler');
});
