<?php

use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\Invoice;
use App\Models\User;
use App\Pdf\ContactDataPdf;
use App\Support\Compliance\ContactDataExport;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');

    $this->company = Company::factory()->create(['legal_name' => 'Numidia Pharma SPA']);
    $this->contact = Contact::factory()->for($this->company)->create([
        'first_name' => 'Samia', 'last_name' => 'Haddad', 'job_title' => 'DG',
        'email' => 'samia.haddad@numidia.dz', 'phone' => '0550 11 22 33',
    ]);
    Interaction::factory()->for($this->contact)->create([
        'type' => 'meeting', 'occurred_at' => '2026-05-04 10:00', 'summary' => 'Présentation de l\'offre d\'audit',
    ]);
    Invoice::factory()->for($this->company)->issued()->create(['contact_id' => $this->contact->id]);
});

it('gathers the contact data, their interactions and the documents that cite them', function () {
    $data = app(ContactDataExport::class)->data($this->contact);

    expect($data['contact'])->toMatchArray([
        'prenom' => 'Samia', 'nom' => 'Haddad', 'fonction' => 'DG',
        'email' => 'samia.haddad@numidia.dz', 'telephone' => '0550 11 22 33',
        'entreprise' => 'Numidia Pharma SPA',
    ])
        ->and($data['echanges'][0])->toMatchArray(['date' => '04/05/2026 10:00', 'resume' => 'Présentation de l\'offre d\'audit'])
        ->and($data['documents'][0]['numero'])->toBe(Invoice::query()->sole()->number);
});

it('produces a readable JSON', function () {
    $json = app(ContactDataExport::class)->json($this->contact);

    expect(json_decode($json, true, flags: JSON_THROW_ON_ERROR)['contact']['nom'])->toBe('Haddad')
        ->and($json)->toContain('Présentation de l\'offre');
});

it('downloads the JSON after password confirmation and logs it without the values', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(EditContact::class, ['record' => $this->contact->getRouteKey()])
        ->callAction('exportJson', ['current_password' => 'password'])
        ->assertHasNoFormErrors()
        ->assertFileDownloaded("donnees-contact-{$this->contact->id}.json");

    $activity = Activity::query()->where('log_name', 'compliance')->sole();

    expect($activity->event)->toBe('exported')
        ->and($activity->subject->is($this->contact))->toBeTrue()
        ->and($activity->properties->toArray())->toBe(['format' => 'json'])
        ->and(json_encode($activity->getAttributes()))->not->toContain('samia.haddad');
});

it('downloads the PDF after password confirmation', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(EditContact::class, ['record' => $this->contact->getRouteKey()])
        ->callAction('exportPdf', ['current_password' => 'password'])
        ->assertHasNoFormErrors()
        ->assertFileDownloaded("donnees-contact-{$this->contact->id}.pdf");

    expect(app(ContactDataPdf::class)->html($this->contact))
        ->toContain('DONNÉES PERSONNELLES')
        ->toContain('Samia Haddad')
        ->toContain('samia.haddad@numidia.dz');
});

it('refuses the export without the right password', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(EditContact::class, ['record' => $this->contact->getRouteKey()])
        ->callAction('exportJson', ['current_password' => 'mauvais'])
        ->assertHasFormErrors(['current_password']);

    expect(Activity::query()->where('log_name', 'compliance')->exists())->toBeFalse();
});
