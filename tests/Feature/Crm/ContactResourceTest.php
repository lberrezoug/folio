<?php

use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Contacts\Pages\CreateContact;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Models\Company;
use App\Models\Contact;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('creates a contact and encrypts e-mail and phone', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create();

    Livewire::test(CreateContact::class)
        ->fillForm([
            'company_id' => $company->id,
            'first_name' => 'Karim',
            'last_name' => 'Haddad',
            'job_title' => 'DG',
            'email' => 'k.haddad@example.dz',
            'phone' => '0550123456',
            'is_signatory' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $contact = Contact::query()->sole();
    expect($contact->email)->toBe('k.haddad@example.dz')
        ->and($contact->is_signatory)->toBeTrue();

    $raw = DB::table('contacts')->where('id', $contact->id)->first(['email', 'phone']);
    expect($raw->email)->not->toContain('haddad')
        ->and($raw->phone)->not->toContain('0550123456');
});

it('requires a name, a company and a valid e-mail', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(CreateContact::class)
        ->fillForm(['last_name' => '', 'company_id' => null, 'email' => 'pas-un-email'])
        ->call('create')
        ->assertHasFormErrors(['last_name' => 'required', 'company_id' => 'required', 'email' => 'email']);
});

it('searches a contact by name', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $wanted = Contact::factory()->create(['last_name' => 'Meziane']);
    $other = Contact::factory()->create(['last_name' => 'Boudiaf']);

    Livewire::test(ListContacts::class)
        ->searchTable('Mezi')
        ->assertCanSeeTableRecords([$wanted])
        ->assertCanNotSeeTableRecords([$other]);
});

it('soft-deletes a contact', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $contact = Contact::factory()->create();

    Livewire::test(ListContacts::class)->callTableAction(DeleteAction::class, $contact);

    $this->assertSoftDeleted($contact);
});

it('closes contacts to the accountant', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());
    $contact = Contact::factory()->create();

    $this->get(ContactResource::getUrl('index'))->assertForbidden();
    $this->get(ContactResource::getUrl('create'))->assertForbidden();
    $this->get(ContactResource::getUrl('edit', ['record' => $contact]))->assertForbidden();
});
