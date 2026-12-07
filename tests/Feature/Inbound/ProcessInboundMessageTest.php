<?php

use App\Actions\Compliance\AnonymizeContact;
use App\Actions\Inbound\AttachInboundToContact;
use App\Actions\Inbound\ProcessInboundMessage;
use App\Enums\InboundRequestStatus;
use App\Enums\InboundSource;
use App\Enums\InteractionType;
use App\Models\Contact;
use App\Models\InboundRequest;
use App\Models\Interaction;
use App\Models\User;
use App\Support\Inbound\InboundMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

function inboundForm(string $email, string $messageId = '<form-1@site>', string $need = 'Besoin d\'un audit'): InboundMessage
{
    return new InboundMessage(
        messageId: $messageId,
        fromEmail: 'contact@example.dz',
        fromName: 'Site',
        replyToEmail: $email,
        subject: 'Demande de contact depuis example.dz',
        text: "FOLIO-FORM v1\nNom: Samir Haddad\nE-mail: {$email}\nTéléphone: 0661 00 00 00\nÉchéance: Dans le mois\nBesoin:\n{$need}",
        receivedAt: CarbonImmutable::parse('2026-11-25 09:30'),
        headers: [],
    );
}

it('creates a "to process" request for an unknown address, with encrypted data', function () {
    $request = app(ProcessInboundMessage::class)->handle(inboundForm('samir@nouveau.dz'));

    expect($request->status)->toBe(InboundRequestStatus::New)
        ->and($request->source)->toBe(InboundSource::Form)
        ->and($request->contact_id)->toBeNull()
        ->and($request->from_email)->toBe('samir@nouveau.dz')
        ->and($request->phone)->toBe('0661 00 00 00');

    $raw = (array) DB::table('inbound_requests')->where('id', $request->id)->first();
    expect(json_encode($raw))->not->toContain('samir@nouveau.dz')
        ->not->toContain('Samir')
        ->not->toContain('audit')
        ->not->toContain('0661');
});

it('suggests the known contact without writing anything to its history (declared address, not proven)', function () {
    $contact = Contact::factory()->create(['email' => 'Samir@Client.dz']);

    $request = app(ProcessInboundMessage::class)->handle(inboundForm('samir@client.dz'));

    expect($request->status)->toBe(InboundRequestStatus::New)
        ->and($request->suggested_contact_id)->toBe($contact->id)
        ->and($request->contact_id)->toBeNull()
        ->and(Interaction::query()->count())->toBe(0);
});

it('writes the request to the history once the link is confirmed', function () {
    $contact = Contact::factory()->create(['email' => 'samir@client.dz']);
    $request = app(ProcessInboundMessage::class)->handle(inboundForm('samir@client.dz'));

    app(AttachInboundToContact::class)->handle($request, $contact, User::factory()->create());

    $interaction = Interaction::query()->sole();
    expect($request->fresh()->status)->toBe(InboundRequestStatus::Processed)
        ->and($interaction->contact_id)->toBe($contact->id)
        ->and($interaction->type)->toBe(InteractionType::Email)
        ->and($interaction->summary)->toContain('Formulaire du site')
        ->and($interaction->summary)->toContain('Besoin d\'un audit');
});

it('distinguishes two messages with the same Message-ID from different senders', function () {
    $legit = app(ProcessInboundMessage::class)->handle(inboundForm('vrai@client.dz', '<same@id>'));
    $forged = app(ProcessInboundMessage::class)->handle(new InboundMessage(
        messageId: '<same@id>', fromEmail: 'pirate@ailleurs.dz', fromName: '', replyToEmail: null,
        subject: 'X', text: 'Y', receivedAt: CarbonImmutable::now(),
    ));

    expect($forged->id)->not->toBe($legit->id);
});

it('never creates the same request twice (Message-ID)', function () {
    $first = app(ProcessInboundMessage::class)->handle(inboundForm('a@b.dz'));
    $again = app(ProcessInboundMessage::class)->handle(inboundForm('a@b.dz'));

    expect($again->id)->toBe($first->id)
        ->and(InboundRequest::query()->count())->toBe(1);
});

it('automatically files automated messages, without history', function () {
    Contact::factory()->create(['email' => 'client@exemple.dz']);

    $request = app(ProcessInboundMessage::class)->handle(new InboundMessage(
        messageId: '<auto@x>', fromEmail: 'client@exemple.dz', fromName: '', replyToEmail: null,
        subject: 'Réponse automatique', text: 'Absent', receivedAt: CarbonImmutable::now(), headers: ['auto-submitted' => 'auto-replied'],
    ));

    expect($request->status)->toBe(InboundRequestStatus::Automatic)
        ->and(Interaction::query()->count())->toBe(0);
});

it('deletes processed, ignored, spam or automated requests after 30 days, unprocessed ones after 90', function () {
    $old = CarbonImmutable::now()->subDays(31);
    foreach ([InboundRequestStatus::Ignored, InboundRequestStatus::Spam, InboundRequestStatus::Automatic, InboundRequestStatus::Processed, InboundRequestStatus::New] as $i => $status) {
        InboundRequest::factory()->create(['status' => $status, 'received_at' => $old, 'message_hash' => str_repeat((string) $i, 64)]);
    }
    InboundRequest::factory()->create(['status' => InboundRequestStatus::Spam, 'received_at' => CarbonImmutable::now()->subDays(5)]);
    InboundRequest::factory()->create(['status' => InboundRequestStatus::New, 'received_at' => CarbonImmutable::now()->subDays(91)]);

    $this->artisan('folio:inbound:prune')->assertSuccessful();

    expect(InboundRequest::query()->pluck('status')->map->value->sort()->values()->all())
        ->toBe(['new', 'spam']);
});

it('deletes the requests of an anonymized contact, including those from its addresses', function () {
    $contact = Contact::factory()->create(['email' => 'efface@client.dz']);
    $contact->secondaryEmails()->create(['email' => 'efface.perso@gmail.com']);
    InboundRequest::factory()->create(['contact_id' => $contact->id, 'status' => InboundRequestStatus::Processed]);
    InboundRequest::factory()->create(['suggested_contact_id' => $contact->id]);
    InboundRequest::factory()->create(['from_email' => 'efface.perso@gmail.com']);
    $other = InboundRequest::factory()->create(['from_email' => 'autre@client.dz']);

    app(AnonymizeContact::class)->handle($contact);

    expect(InboundRequest::query()->pluck('id')->all())->toBe([$other->id]);
});
