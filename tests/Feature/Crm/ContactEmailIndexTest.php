<?php

use App\Actions\Compliance\AnonymizeContact;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Support\Crm\EmailIndex;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('indexes the e-mail address of a contact without storing it in clear text', function () {
    $contact = Contact::factory()->create(['email' => 'Amina.Benali@Example.DZ']);

    $hash = DB::table('contacts')->where('id', $contact->id)->value('email_hash');

    expect($hash)->toBe(EmailIndex::hash('amina.benali@example.dz'))
        ->and($hash)->not->toContain('amina')
        ->and(EmailIndex::hash(' AMINA.benali@example.dz '))->toBe($hash);
});

it('updates the index when the address changes or disappears', function () {
    $contact = Contact::factory()->create(['email' => 'avant@example.dz']);

    $contact->update(['email' => 'apres@example.dz']);
    expect($contact->fresh()->email_hash)->toBe(EmailIndex::hash('apres@example.dz'));

    $contact->update(['email' => null]);
    expect($contact->fresh()->email_hash)->toBeNull();
});

it('finds a contact by primary or secondary address, case-insensitively', function () {
    $contact = Contact::factory()->create(['email' => 'principal@example.dz']);
    $contact->secondaryEmails()->create(['email' => 'perso@gmail.com']);
    Contact::factory()->create(['email' => 'autre@example.dz']);

    expect(Contact::findByEmail('PRINCIPAL@example.dz')?->id)->toBe($contact->id)
        ->and(Contact::findByEmail('Perso@Gmail.com')?->id)->toBe($contact->id)
        ->and(Contact::findByEmail('inconnu@example.dz'))->toBeNull();
});

it('encrypts the secondary address and refuses a duplicate', function () {
    $contact = Contact::factory()->create();
    $secondary = $contact->secondaryEmails()->create(['email' => 'double@example.dz']);

    $raw = DB::table('contact_emails')->where('id', $secondary->id)->value('email');
    expect((string) $raw)->not->toContain('double@example.dz');

    expect(fn () => Contact::factory()->create()->secondaryEmails()->create(['email' => 'DOUBLE@example.dz']))
        ->toThrow(QueryException::class);
});

it('erases the index and secondary addresses on anonymisation', function () {
    $contact = Contact::factory()->create(['email' => 'efface@example.dz']);
    $contact->secondaryEmails()->create(['email' => 'efface-perso@example.dz']);

    app(AnonymizeContact::class)->handle($contact);

    expect(DB::table('contacts')->where('id', $contact->id)->value('email_hash'))->toBeNull()
        ->and(ContactEmail::query()->count())->toBe(0)
        ->and(Contact::findByEmail('efface@example.dz'))->toBeNull();
});

it('rebuilds the index of all contacts (APP_KEY change)', function () {
    $contact = Contact::factory()->create(['email' => 'reindex@example.dz']);
    $secondary = $contact->secondaryEmails()->create(['email' => 'reindex-2@example.dz']);
    DB::table('contacts')->update(['email_hash' => null]);
    DB::table('contact_emails')->update(['email_hash' => str_repeat('0', 64)]);

    $this->artisan('folio:contacts:reindex-emails')->assertSuccessful();

    expect($contact->fresh()->email_hash)->toBe(EmailIndex::hash('reindex@example.dz'))
        ->and($secondary->fresh()->email_hash)->toBe(EmailIndex::hash('reindex-2@example.dz'));
});
