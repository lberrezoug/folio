<?php

use App\Filament\Resources\Contacts\ContactResource;
use App\Models\Company;
use App\Models\Contact;
use App\Models\User;
use Filament\Facades\Filament;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    $company = Company::factory()->create(['legal_name' => 'Atlas Logistique SPA']);
    Contact::factory()->for($company)->create(['first_name' => 'Karim', 'last_name' => 'Haddad']);
    Contact::factory()->for($company)->create(['first_name' => 'Mohamed', 'last_name' => 'Merabet']);
});

function contactSearchTitles(string $search): array
{
    return ContactResource::getGlobalSearchResults($search)->map(fn ($result): string => (string) $result->title)->all();
}

it('finds a contact by first name, by last name, or by both', function (string $search) {
    expect(contactSearchTitles($search))->toBe(['Karim Haddad']);
})->with(['first name' => 'Karim', 'last name' => 'Haddad', 'both' => 'Karim Haddad', 'any case' => 'kArIm haddad', 'part of a name' => 'arim']);

it('needs every word to match the same contact', function () {
    expect(contactSearchTitles('Karim Merabet'))->toBe([]);
});

it('shows the full name and the company of each result', function () {
    $result = ContactResource::getGlobalSearchResults('Mohamed')->first();

    expect((string) $result->title)->toBe('Mohamed Merabet')
        ->and($result->details)->toBe([__('contacts.fields.company') => 'Atlas Logistique SPA']);
});

it('does not search the e-mail addresses, which are encrypted', function () {
    $contact = Contact::query()->where('last_name', 'Haddad')->firstOrFail();
    $contact->email = 'karim.haddad@secret.example';
    $contact->save();

    expect(contactSearchTitles('secret.example'))->toBe([]);
});
