<?php

use App\Actions\Compliance\AnonymizeContact;
use App\Actions\Inbound\AttachInboundToCompany;
use App\Actions\Inbound\AttachInboundToContact;
use App\Actions\Inbound\ConvertInboundToProspect;
use App\Actions\Inbound\CreateOpportunityFromInbound;
use App\Actions\Inbound\DismissInbound;
use App\Enums\CompanySource;
use App\Enums\InboundRequestStatus;
use App\Enums\InboundSource;
use App\Exceptions\InboundException;
use App\Filament\Resources\InboundRequests\InboundRequestResource;
use App\Filament\Resources\InboundRequests\Pages\ListInboundRequests;
use App\Models\Company;
use App\Models\Contact;
use App\Models\InboundRequest;
use App\Models\Interaction;
use App\Models\Opportunity;
use App\Models\User;
use App\Support\Inbound\InboundSuggestions;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->owner = User::factory()->withAppAuthentication()->create();
    $this->actingAs($this->owner);
});

function inboundPending(array $attributes = []): InboundRequest
{
    return InboundRequest::factory()->create([
        'source' => InboundSource::Form,
        'from_name' => 'Nadia Kaci',
        'from_email' => 'nadia@sonelgaz.dz',
        'phone' => '0550 11 22 33',
        'body' => 'Audit de sécurité',
        ...$attributes,
    ]);
}

it('creates a prospect (company, contact, history) from a request', function () {
    $request = inboundPending();

    app(ConvertInboundToProspect::class)->handle($request, ['legal_name' => 'Sonelgaz Distribution', 'first_name' => 'Nadia', 'last_name' => 'Kaci'], $this->owner);

    $request->refresh();
    $contact = Contact::query()->sole();
    expect($request->status)->toBe(InboundRequestStatus::Processed)
        ->and($request->processed_by)->toBe($this->owner->id)
        ->and($request->contact_id)->toBe($contact->id)
        ->and($contact->company->legal_name)->toBe('Sonelgaz Distribution')
        ->and($contact->company->source)->toBe(CompanySource::Website)
        ->and($contact->email)->toBe('nadia@sonelgaz.dz')
        ->and($contact->phone)->toBe('0550 11 22 33')
        ->and(Interaction::query()->sole()->contact_id)->toBe($contact->id);
});

it('adds the person as a contact of an existing company', function () {
    $company = Company::factory()->create();
    $request = inboundPending();

    app(AttachInboundToCompany::class)->handle($request, $company, ['first_name' => 'Nadia', 'last_name' => 'Kaci'], $this->owner);

    $contact = Contact::query()->sole();
    expect($contact->company_id)->toBe($company->id)
        ->and($request->fresh()->status)->toBe(InboundRequestStatus::Processed)
        ->and(Interaction::query()->count())->toBe(1);
});

it('links the request to an existing contact with a secondary address', function () {
    $contact = Contact::factory()->create(['email' => 'nadia.kaci@sonelgaz.dz']);
    $request = inboundPending(['from_email' => 'nadia.perso@gmail.com']);

    app(AttachInboundToContact::class)->handle($request, $contact, $this->owner);

    expect($contact->secondaryEmails()->sole()->email)->toBe('nadia.perso@gmail.com')
        ->and(Contact::findByEmail('nadia.perso@gmail.com')?->id)->toBe($contact->id)
        ->and($request->fresh()->contact_id)->toBe($contact->id)
        ->and(Interaction::query()->sole()->contact_id)->toBe($contact->id);
});

it('does not add a secondary address if it is already the contact\'s', function () {
    $contact = Contact::factory()->create(['email' => 'nadia@sonelgaz.dz']);

    app(AttachInboundToContact::class)->handle(inboundPending(), $contact, $this->owner);

    expect($contact->secondaryEmails()->count())->toBe(0);
});

it('creates an opportunity linked to the request\'s company and contact', function () {
    $contact = Contact::factory()->create();
    $request = inboundPending(['status' => InboundRequestStatus::Processed, 'contact_id' => $contact->id, 'company_id' => $contact->company_id]);

    app(CreateOpportunityFromInbound::class)->handle($request, 'Audit de sécurité');

    $opportunity = Opportunity::query()->sole();
    expect($opportunity->company_id)->toBe($contact->company_id)
        ->and($opportunity->contact_id)->toBe($contact->id)
        ->and($opportunity->title)->toBe('Audit de sécurité')
        ->and($request->fresh()->opportunity_id)->toBe($opportunity->id);
});

it('refuses an opportunity without a company, and a second opportunity', function () {
    expect(fn () => app(CreateOpportunityFromInbound::class)->handle(inboundPending(), 'X'))
        ->toThrow(InboundException::class);

    $contact = Contact::factory()->create();
    $request = inboundPending(['status' => InboundRequestStatus::Processed, 'contact_id' => $contact->id, 'company_id' => $contact->company_id]);
    app(CreateOpportunityFromInbound::class)->handle($request, 'Première');

    expect(fn () => app(CreateOpportunityFromInbound::class)->handle($request->fresh(), 'Seconde'))
        ->toThrow(InboundException::class);
});

it('ignores or marks as spam, then refuses any other handling', function () {
    $ignored = inboundPending();
    $spam = inboundPending(['message_hash' => str_repeat('b', 64)]);

    app(DismissInbound::class)->handle($ignored, InboundRequestStatus::Ignored, $this->owner);
    app(DismissInbound::class)->handle($spam, InboundRequestStatus::Spam, $this->owner);

    expect($ignored->fresh()->status)->toBe(InboundRequestStatus::Ignored)
        ->and($spam->fresh()->status)->toBe(InboundRequestStatus::Spam)
        ->and(fn () => app(ConvertInboundToProspect::class)->handle($ignored->fresh(), ['legal_name' => 'X', 'last_name' => 'Y'], $this->owner))
        ->toThrow(InboundException::class);
});

it('refuses linking to an anonymized contact', function () {
    $contact = Contact::factory()->create();
    app(AnonymizeContact::class)->handle($contact);

    expect(fn () => app(AttachInboundToContact::class)->handle(inboundPending(), $contact->fresh(), $this->owner))
        ->toThrow(InboundException::class);
});

it('links to the suggested contact in one click', function () {
    $contact = Contact::factory()->create(['email' => 'nadia@sonelgaz.dz']);
    $request = inboundPending(['suggested_contact_id' => $contact->id]);

    Livewire::test(ListInboundRequests::class)
        ->assertTableColumnStateSet('suggestedContact.full_name', $contact->full_name, $request)
        ->callAction(TestAction::make('attachSuggested')->table($request))
        ->assertNotified();

    expect($request->fresh()->status)->toBe(InboundRequestStatus::Processed)
        ->and($request->fresh()->contact_id)->toBe($contact->id);
});

it('suggests companies whose contacts share the domain, never for gmail', function () {
    $sonelgaz = Contact::factory()->create(['email' => 'directeur@sonelgaz.dz'])->company;
    Contact::factory()->create(['email' => 'autre@ailleurs.dz']);
    Contact::factory()->create(['email' => 'quelqu.un@gmail.com']);

    expect(InboundSuggestions::companies(inboundPending())->pluck('id')->all())->toBe([$sonelgaz->id])
        ->and(InboundSuggestions::companies(inboundPending(['from_email' => 'x@gmail.com', 'message_hash' => str_repeat('c', 64)])))->toBeEmpty();
});

it('shows the inbox to the owner with the counter, and closes it to the accountant', function () {
    $request = inboundPending();

    expect(InboundRequestResource::getNavigationBadge())->toBe('1');
    Livewire::test(ListInboundRequests::class)
        ->assertCanSeeTableRecords([$request])
        ->assertActionVisible(TestAction::make('createProspect')->table($request));

    // Personal data of prospects: the accountant only sees accounting records.
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create())
        ->get(InboundRequestResource::getUrl('index'))
        ->assertForbidden();
});

it('creates the prospect from the list', function () {
    $request = inboundPending();

    Livewire::test(ListInboundRequests::class)
        ->callAction(TestAction::make('createProspect')->table($request), ['legal_name' => 'Sonelgaz', 'first_name' => 'Nadia', 'last_name' => 'Kaci'])
        ->assertHasNoActionErrors()
        ->assertNotified();

    expect($request->fresh()->status)->toBe(InboundRequestStatus::Processed);
});
