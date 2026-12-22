<?php

use App\Actions\Billing\IssueInvoice;
use App\Actions\Compliance\AnonymizeContact;
use App\Enums\ApiAbility;
use App\Enums\ApiSharing;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Models\ApiReference;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Support\Api\ApiRecords;
use App\Support\Api\ApiRevision;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    config(['folio.api.rate_per_minute' => 1000, 'folio.api.writes_per_minute' => 1000]);
    apiEnable();
    [, $plain] = apiToken();
    $this->withToken($plain);
    $this->company = Company::factory()->create(['api_sharing' => 'always', 'legal_name' => 'Existing SPA', 'notes' => 'SECRET-notes'])->fresh();
});

afterEach(fn () => File::delete(config('folio.api.seal_path')));

function crmError(TestResponse $response, int $status, string $code): void
{
    $response->assertStatus($status)->assertJsonPath('error.code', $code);
}

/** The "revision" a client has just read. */
function crmSeen(Company|Contact|Contract $record): string
{
    return ApiRevision::of($record->fresh());
}

/** @return array<string, mixed> */
function crmCompany(array $overrides = []): array
{
    return [
        'external_reference' => 'CO-1', 'legal_name' => 'New SARL', 'legal_form' => 'sarl', 'address' => "1 Example Street\nAlgiers",
        'nif' => '123456789012345', 'rc' => '16/00-1234567', 'nis' => '987654321', 'locale' => 'en', ...$overrides,
    ];
}

it('creates a company its program can read at once', function () {
    $response = $this->postJson('/api/v1/companies', crmCompany())->assertCreated();
    $company = Company::query()->where('legal_name', 'New SARL')->sole();

    expect(array_keys($response->json('data')))->toBe(['id', 'external_reference', 'url', 'revision', 'created_at', 'updated_at'])
        ->and($response->getContent())->not->toContain('123456789012345')
        ->and($company->api_sharing)->toBe(ApiSharing::Always)
        ->and($company->client_since)->toBeNull()
        ->and($company->api_token_name)->toBe('Test client');

    $this->getJson("/api/v1/companies/{$company->public_id}")->assertOk()->assertJsonPath('data.external_reference', 'CO-1');
    expect($this->getJson("/api/v1/companies/{$company->public_id}/details")->assertOk()->json('data'))->toMatchArray([
        'legal_name' => 'New SARL', 'legal_form' => 'sarl', 'address' => "1 Example Street\nAlgiers",
        'nif' => '123456789012345', 'rc' => '16/00-1234567', 'nis' => '987654321',
    ]);

    // Encrypted in the database, absent from the activity log.
    expect(DB::table('companies')->where('id', $company->id)->value('nif'))->not->toContain('123456789012345')
        ->and(Activity::query()->get()->toJson())->not->toContain('123456789012345');

    $this->postJson('/api/v1/companies', crmCompany(['legal_name' => 'Other']))->assertOk()->assertJsonPath('data.id', $company->public_id);
    expect(Company::query()->count())->toBe(2);
});

it('does not give back a company deleted or withdrawn since', function () {
    $this->postJson('/api/v1/companies', crmCompany())->assertCreated();
    $company = Company::query()->where('legal_name', 'New SARL')->sole();

    $company->update(['api_sharing' => 'never']);
    $this->postJson('/api/v1/companies', crmCompany())->assertNotFound();

    $company->delete();
    crmError($this->postJson('/api/v1/companies', crmCompany()), 410, 'draft_deleted');
});

it('changes only the fields sent, on any shared company', function () {
    $this->company->update(['nif' => '111111111111111', 'address' => 'Old']);

    $this->patchJson("/api/v1/companies/{$this->company->public_id}", ['revision' => crmSeen($this->company), 'address' => 'New', 'rc' => null])->assertOk();

    $company = $this->company->fresh();
    expect($company->address)->toBe('New')->and($company->rc)->toBeNull()
        ->and($company->nif)->toBe('111111111111111')->and($company->legal_name)->toBe('Existing SPA')->and($company->notes)->toBe('SECRET-notes');

    $entry = Activity::query()->where('event', 'api record changed')->sole();
    expect($entry->properties['fields'])->toContain('address')->not->toContain('nif')
        ->and($entry->properties['token'])->toBe('Test client');
});

it('never overwrites a change made since the last read', function () {
    $contact = Contact::factory()->for($this->company)->create();
    $contract = Contract::factory()->for($this->company)->create();
    $records = [
        ["companies/{$this->company->public_id}", $this->company, ['legal_name' => 'By the API'], fn () => $this->company->fresh()->update(['legal_name' => 'By hand'])],
        ["contacts/{$contact->public_id}", $contact, ['last_name' => 'Api'], fn () => $contact->fresh()->update(['last_name' => 'Hand'])],
        ["contracts/{$contract->public_id}", $contract, ['title' => 'By the API'], fn () => $contract->fresh()->update(['title' => 'By hand'])],
    ];

    foreach ($records as [$path, $record, $change, $byHand]) {
        $seen = crmSeen($record);
        $byHand();
        crmError($this->patchJson("/api/v1/{$path}", ['revision' => $seen, ...$change]), 409, 'changed_since');
        $this->patchJson("/api/v1/{$path}", ['revision' => crmSeen($record), ...$change])->assertOk();
    }
});

it('gives the new revision with the answer, and ignores what the API cannot change', function () {
    $url = "/api/v1/companies/{$this->company->public_id}";
    $read = $this->getJson($url)->json('data.revision');
    // Notes and bookkeeping are not what the client read.
    $this->company->update(['notes' => 'Changed by hand']);
    $this->company->fresh()->markAsClient();

    $next = $this->patchJson($url, ['revision' => $read, 'rc' => 'one'])->assertOk()->json('data.revision');
    $this->patchJson($url, ['revision' => $next, 'rc' => 'two'])->assertOk();
    crmError($this->patchJson($url, ['revision' => $read, 'rc' => 'three']), 409, 'changed_since');

    expect($this->company->fresh()->rc)->toBe('two')->and($this->company->fresh()->notes)->toBe('Changed by hand')
        ->and($this->getJson($url.'/details')->json('data.revision'))->toBe($this->getJson('/api/v1/companies')->json('data.0.revision'));
});

it('refuses a change when the company is withdrawn or deleted at that very moment', function (string $how) {
    $contact = Contact::factory()->for($this->company)->create()->fresh();
    [$token] = apiToken();
    $how === 'delete' ? $this->company->delete() : $this->company->update(['api_sharing' => 'never']);

    foreach ([$this->company, $contact] as $record) {
        try {
            app(ApiRecords::class)->change($token, $record, ApiRevision::of($record), $record instanceof Contact ? ['last_name' => 'x'] : ['rc' => 'x']);
            $this->fail('The change went through.');
        } catch (HttpResponseException $exception) {
            expect($exception->getResponse()->getStatusCode())->toBe(404);
        }
    }

    expect($contact->fresh()->last_name)->not->toBe('x');
})->with(['delete', 'withdraw']);

it('logs nothing when nothing changes', function () {
    $this->company->update(['nif' => '111111111111111']);

    $this->patchJson("/api/v1/companies/{$this->company->public_id}", ['revision' => crmSeen($this->company), 'nif' => '111111111111111'])->assertOk();

    expect(Activity::query()->where('event', 'api record changed')->count())->toBe(0);
});

it('validates companies, contacts and contracts strictly', function (string $path, array $body, string $field) {
    $contact = Contact::factory()->for($this->company)->create();
    $contract = Contract::factory()->for($this->company)->create(['starts_on' => '2026-06-01', 'ends_on' => null]);
    $path = strtr($path, ['{company}' => $this->company->public_id, '{contact}' => $contact->public_id, '{contract}' => $contract->public_id]);
    $record = str_starts_with($path, 'contacts/') ? $contact : (str_starts_with($path, 'contracts/') ? $contract : $this->company);
    $patch = preg_match('/^(companies|contacts|contracts)\/[^\/]+$/', $path) === 1;
    $body = $patch ? ['revision' => crmSeen($record), ...$body] : ['external_reference' => 'X-1', ...$body];

    $response = $patch ? $this->patchJson('/api/v1/'.$path, $body) : $this->postJson('/api/v1/'.$path, $body);

    crmError($response, 422, 'invalid_parameter');
    expect($response->json('error.message'))->toContain($field);
})->with([
    'notes' => ['companies/{company}', ['notes' => 'x'], 'unknown field'],
    'sharing' => ['companies/{company}', ['api_sharing' => 'never'], 'unknown field'],
    'nothing to change' => ['companies/{company}', [], 'at least one field'],
    'no revision' => ['companies/{company}', ['revision' => null, 'rc' => 'x'], 'revision'],
    'malformed revision' => ['companies/{company}', ['revision' => 'abc', 'rc' => 'x'], 'revision'],
    'empty name' => ['companies/{company}', ['legal_name' => null], 'legal_name'],
    'company without name' => ['companies', [], 'legal_name'],
    'short NIF' => ['companies/{company}', ['nif' => '123'], 'nif'],
    'unknown legal form' => ['companies/{company}', ['legal_form' => 'gmbh'], 'legal_form'],
    'unknown language' => ['companies/{company}', ['locale' => 'xx'], 'locale'],
    'template mark' => ['companies/{company}', ['address' => '{{ x }}'], 'address'],
    'contact without name' => ['companies/{company}/contacts', ['first_name' => 'A'], 'last_name'],
    'bad e-mail' => ['contacts/{contact}', ['email' => 'nobody'], 'email'],
    'bad phone' => ['contacts/{contact}', ['phone' => 'call me'], 'phone'],
    'flag as text' => ['contacts/{contact}', ['is_signatory' => 'yes'], 'is_signatory'],
    'other company' => ['contacts/{contact}', ['company_id' => 'x'], 'unknown field'],
    'impossible date' => ['contracts/{contract}', ['ends_on' => '2026-02-30'], 'ends_on'],
    'end before the start kept' => ['contracts/{contract}', ['ends_on' => '2026-05-31'], 'ends_on'],
    'amount as a number' => ['contracts/{contract}', ['amount' => 5], 'amount'],
    'state of a contract' => ['contracts/{contract}', ['status' => 'signed'], 'unknown field'],
]);

it('creates and changes contacts, without leaking their details', function () {
    $response = $this->postJson("/api/v1/companies/{$this->company->public_id}/contacts", [
        'external_reference' => 'P-1', 'first_name' => 'Samia', 'last_name' => 'Haddad', 'email' => 'samia@example.com', 'phone' => '+213 555 00 00 00', 'is_billing_contact' => true,
    ])->assertCreated();
    $contact = Contact::query()->sole();
    expect($response->getContent())->not->toContain('samia')->and($contact->email_hash)->not->toBeNull()
        ->and(Contact::findByEmail('SAMIA@example.com')?->is($contact))->toBeTrue();

    $this->patchJson("/api/v1/contacts/{$contact->public_id}", ['revision' => crmSeen($contact), 'email' => 'new@example.com', 'phone' => null])->assertOk();

    expect(Contact::findByEmail('new@example.com')?->is($contact))->toBeTrue()
        ->and($this->getJson("/api/v1/contacts/{$contact->public_id}/details")->json('data'))->toMatchArray([
            'email' => 'new@example.com', 'phone' => null, 'is_billing_contact' => true, 'is_signatory' => false, 'external_reference' => 'P-1',
        ])
        ->and(Activity::query()->get()->toJson())->not->toContain('example.com')->not->toContain('555 00');
});

it('never fills in an anonymised contact again', function () {
    $contact = Contact::factory()->for($this->company)->create(['phone' => '0555000000']);
    app(AnonymizeContact::class)->handle($contact);

    crmError($this->patchJson("/api/v1/contacts/{$contact->public_id}", ['revision' => crmSeen($contact), 'last_name' => 'Back']), 409, 'invalid_state');
    expect($this->getJson("/api/v1/contacts/{$contact->public_id}/details")->json('data.phone'))->toBeNull();
    crmError($this->postJson('/api/v1/quotes', [
        'company_id' => $this->company->public_id, 'contact_id' => $contact->public_id, 'subject' => 'x', 'external_reference' => 'Q',
        'lines' => [['label' => 'A', 'quantity' => '1', 'unit' => 'flat']],
    ]), 422, 'invalid_parameter');
});

it('accepts a contact of the company on quotes and invoices', function () {
    $contact = Contact::factory()->for($this->company)->create();
    $stranger = Contact::factory()->create();

    foreach (['quotes', 'invoices'] as $path) {
        $body = ['company_id' => $this->company->public_id, 'subject' => 'x', 'external_reference' => 'R-1', 'lines' => [['label' => 'A', 'quantity' => '1', 'unit' => 'flat']]];
        $id = $this->postJson("/api/v1/{$path}", [...$body, 'contact_id' => $contact->public_id])->assertCreated()->json('data.id');
        $this->getJson("/api/v1/{$path}/{$id}")->assertJsonPath('data.contact_id', $contact->public_id);
        crmError($this->postJson("/api/v1/{$path}", [...$body, 'external_reference' => 'R-2', 'contact_id' => $stranger->public_id]), 422, 'invalid_parameter');
    }
});

it('creates a draft contract and changes it until it is issued', function () {
    $contact = Contact::factory()->for($this->company)->create();
    $quote = SalesDocument::factory()->for($this->company)->hasLines(1, ['unit_price' => '5000.00'])->issued()->create();
    $id = $this->postJson('/api/v1/contracts', [
        'external_reference' => 'K-1', 'type' => 'contract', 'company_id' => $this->company->public_id, 'contact_id' => $contact->public_id,
        'quote_id' => $quote->public_id, 'title' => 'Support', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31',
    ])->assertCreated()->json('data.id');
    $contract = Contract::query()->sole();

    expect($contract->status)->toBe(ContractStatus::Draft)->and($contract->number)->toBeNull()
        ->and($this->getJson("/api/v1/contracts/{$id}")->json('data'))->toMatchArray([
            'reference' => null, 'title' => 'Support', 'status' => 'draft', 'contact_id' => $contact->public_id, 'quote_id' => $quote->public_id,
            'parent_id' => null, 'amount' => (string) $quote->fresh()->total, 'currency' => 'DZD', 'external_reference' => 'K-1',
        ]);
    $this->getJson('/api/v1/contracts')->assertJsonCount(0, 'data');

    $this->patchJson("/api/v1/contracts/{$id}", ['revision' => crmSeen($contract), 'amount' => '6000.50'])->assertOk();
    expect((string) $contract->fresh()->amount)->toBe('6000.50');

    $contract->fresh()->forceFill(['number' => 'CTR-2026-001', 'status' => ContractStatus::Issued])->save();
    crmError($this->patchJson("/api/v1/contracts/{$id}", ['revision' => crmSeen($contract), 'title' => 'x']), 409, 'invalid_state');
});

it('checks the records a contract is linked to', function () {
    $body = ['external_reference' => 'K-1', 'type' => 'contract', 'company_id' => $this->company->public_id, 'title' => 'x'];
    $draft = Contract::factory()->for($this->company)->create();
    $foreign = Contract::factory()->create();
    $draftQuote = SalesDocument::factory()->for($this->company)->create();

    crmError($this->postJson('/api/v1/contracts', [...$body, 'type' => 'addendum']), 422, 'invalid_parameter');
    crmError($this->postJson('/api/v1/contracts', [...$body, 'parent_id' => $draft->public_id]), 422, 'invalid_parameter');
    crmError($this->postJson('/api/v1/contracts', [...$body, 'type' => 'addendum', 'parent_id' => $foreign->public_id]), 422, 'invalid_parameter');
    crmError($this->postJson('/api/v1/contracts', [...$body, 'type' => 'addendum', 'parent_id' => $draft->public_id]), 409, 'invalid_state');
    crmError($this->postJson('/api/v1/contracts', [...$body, 'quote_id' => $draftQuote->public_id]), 422, 'invalid_parameter');
    expect(ApiReference::query()->count())->toBe(0);

    $draft->forceFill(['number' => 'CTR-2026-001', 'status' => ContractStatus::Issued])->save();
    $this->postJson('/api/v1/contracts', [...$body, 'type' => 'addendum', 'parent_id' => $draft->public_id])->assertCreated();
    expect(Contract::query()->where('type', ContractType::Addendum)->sole()->parent_id)->toBe($draft->id);
});

it('hides everything of a company that is not shared', function () {
    $hidden = Company::factory()->create(['api_sharing' => 'never']);
    $contact = Contact::factory()->for($hidden)->create();
    $contract = Contract::factory()->for($hidden)->create();
    $any = str_repeat('a', 32);

    foreach (["companies/{$hidden->public_id}/details", "contacts/{$contact->public_id}/details", "contracts/{$contract->public_id}"] as $path) {
        $this->getJson('/api/v1/'.$path)->assertNotFound();
    }
    $this->patchJson("/api/v1/companies/{$hidden->public_id}", ['revision' => $any, 'rc' => 'x'])->assertNotFound();
    $this->patchJson("/api/v1/contacts/{$contact->public_id}", ['revision' => $any, 'last_name' => 'x'])->assertNotFound();
    $this->patchJson("/api/v1/contracts/{$contract->public_id}", ['revision' => $any, 'title' => 'x'])->assertNotFound();
    $this->postJson("/api/v1/companies/{$hidden->public_id}/contacts", ['external_reference' => 'A', 'last_name' => 'x'])->assertNotFound();
    $this->postJson('/api/v1/contracts', ['external_reference' => 'A', 'type' => 'nda', 'company_id' => $hidden->public_id, 'title' => 'x'])->assertNotFound();
});

it('leaves an issued invoice with the details it was issued with', function () {
    $this->company->update(['address' => 'Old address']);
    $invoice = Invoice::factory()->for($this->company)->hasLines(1)->create();
    app(IssueInvoice::class)->handle($invoice);
    $before = $invoice->fresh()->clientDetails();

    $this->patchJson("/api/v1/companies/{$this->company->public_id}", ['revision' => crmSeen($this->company), 'address' => 'New address', 'legal_name' => 'Renamed'])->assertOk();

    expect($invoice->fresh()->clientDetails())->toBe($before);
});

it('requires the exact permission for each write', function () {
    $contact = Contact::factory()->for($this->company)->create();
    $contract = Contract::factory()->for($this->company)->create();
    $calls = [
        ['companies:write', 'postJson', 'companies'], ['companies:write', 'patchJson', "companies/{$this->company->public_id}"],
        ['contacts:write', 'postJson', "companies/{$this->company->public_id}/contacts"], ['contacts:write', 'patchJson', "contacts/{$contact->public_id}"],
        ['contracts:write', 'postJson', 'contracts'], ['contracts:write', 'patchJson', "contracts/{$contract->public_id}"],
    ];

    foreach (ApiAbility::cases() as $ability) {
        [, $plain] = apiToken([$ability]);

        foreach ($calls as [$needed, $method, $path]) {
            // An empty body: a token that may write gets as far as the validation.
            $this->withToken($plain)->{$method}('/api/v1/'.$path)->assertStatus($needed === $ability->value ? 422 : 403);
        }
    }
});
