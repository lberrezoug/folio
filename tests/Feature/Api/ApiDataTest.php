<?php

use App\Actions\Compliance\AnonymizeContact;
use App\Enums\ApiAbility;
use App\Enums\ContractStatus;
use App\Enums\MissionStatus;
use App\Enums\SalesDocumentStatus;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\Payment;
use App\Models\SalesDocument;
use Illuminate\Support\Facades\File;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    apiEnable();
    $this->travelTo('2026-10-01 09:00:00');
    [, $this->plain] = apiToken(days: 365);
});

afterEach(fn () => File::delete(config('folio.api.seal_path')));

/** @return list<string> */
function apiIds(object $test, string $url): array
{
    return array_column($test->withToken($test->plain)->getJson($url)->assertOk()->json('data'), 'id');
}

/** A shared company with one record of each kind, every sensitive field filled with a marker. */
function apiFullCompany(): array
{
    $company = Company::factory()->create([
        'legal_name' => 'Atlas SPA', 'api_sharing' => 'always', 'locale' => 'en',
        'address' => 'SECRET-address', 'nif' => '999999999999999', 'rc' => 'SECRET-rc', 'nis' => 'SECRET-nis',
        'notes' => 'SECRET-notes', 'purchasing_process' => 'SECRET-process', 'usual_payment_method' => 'SECRET-method',
    ]);
    $contact = Contact::factory()->for($company)->create([
        'first_name' => 'Samia', 'last_name' => 'Haddad', 'job_title' => 'Director',
        'email' => 'samia@atlas.test', 'phone' => 'SECRET-phone',
    ]);
    $contract = Contract::factory()->for($company)->create([
        'title' => 'Support', 'amount' => '987654.32', 'file_path' => 'contracts/SECRET-file.pdf',
    ]);
    $contract->forceFill(['number' => 'CTR-2026-001', 'status' => ContractStatus::Issued, 'issued_on' => '2026-09-01'])->save();
    $quote = SalesDocument::factory()->for($company)->create(['subject' => 'SECRET-subject']);
    $mission = Mission::factory()->create([
        'company_id' => $company->id, 'sales_document_id' => $quote->id, 'title' => 'Migration', 'daily_rate' => '87654.00',
    ]);

    return [$company->fresh(), $contact->fresh(), $contract->fresh(), $mission->fresh()];
}

it('returns exactly the listed fields, and no sensitive value', function () {
    [$company, $contact, $contract, $mission] = apiFullCompany();
    $dates = ['created_at', 'updated_at'];

    $expected = [
        '/api/v1/companies' => ['id', 'legal_name', 'locale', 'external_reference', 'url', 'revision', ...$dates],
        '/api/v1/contacts' => ['id', 'company_id', 'first_name', 'last_name', 'job_title', 'email', 'anonymized_at', 'external_reference', 'url', 'revision', ...$dates],
        '/api/v1/contracts' => ['id', 'company_id', 'type', 'reference', 'title', 'status', 'issued_on', 'signed_on', 'starts_on', 'ends_on', 'external_reference', 'url', 'revision', ...$dates],
        '/api/v1/missions' => ['id', 'company_id', 'title', 'status', 'starts_on', 'planned_end_on', 'ended_on', 'external_reference', 'url', 'revision', ...$dates],
    ];

    foreach ($expected as $url => $keys) {
        $response = $this->withToken($this->plain)->getJson($url)->assertOk()->assertJsonCount(1, 'data');

        expect(array_keys($response->json('data.0')))->toBe($keys, $url)
            ->and($response->getContent())->not->toContain('SECRET')
            ->not->toContain('999999999999999')
            ->not->toContain('987654')
            ->not->toContain('87654');
    }

    $one = $this->withToken($this->plain)->getJson("/api/v1/companies/{$company->public_id}")->assertOk();
    expect(array_keys($one->json('data')))->toBe($expected['/api/v1/companies'])
        ->and($one->json('data.id'))->toBe($company->public_id)->not->toBe((string) $company->id)
        ->and($one->json('data.locale'))->toBe('en')
        ->and($one->getContent())->not->toContain('SECRET');

    $this->withToken($this->plain)->getJson("/api/v1/companies/{$company->public_id}/contacts")
        ->assertJsonPath('data.0.id', $contact->public_id)
        ->assertJsonPath('data.0.company_id', $company->public_id)
        ->assertJsonPath('data.0.email', 'samia@atlas.test');
    $this->withToken($this->plain)->getJson('/api/v1/contracts')->assertJsonPath('data.0.reference', 'CTR-2026-001');
});

it('does not take the numeric identifier of a company', function () {
    $company = Company::factory()->create(['api_sharing' => 'always']);

    $this->withToken($this->plain)->getJson("/api/v1/companies/{$company->id}")->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
});

it('leaves draft contracts out', function () {
    $company = Company::factory()->create(['api_sharing' => 'always']);
    Contract::factory()->for($company)->create();

    expect(apiIds($this, '/api/v1/contracts'))->toBe([]);
});

it('shares clients only, until the choice of the company says otherwise', function () {
    $prospect = Company::factory()->create();
    $forced = Company::factory()->create(['api_sharing' => 'always']);
    $client = Company::factory()->create();
    Invoice::factory()->for($client)->issued()->create();
    $hidden = Company::factory()->create(['api_sharing' => 'never']);
    Invoice::factory()->for($hidden)->issued()->create();
    Contact::factory()->for($prospect)->create();
    Contact::factory()->for($hidden)->create();

    expect(apiIds($this, '/api/v1/companies'))->toEqualCanonicalizing([$forced->public_id, $client->public_id])
        ->and(apiIds($this, '/api/v1/contacts'))->toBe([]);

    $this->withToken($this->plain)->getJson("/api/v1/companies/{$prospect->public_id}")->assertNotFound();
    $this->withToken($this->plain)->getJson("/api/v1/companies/{$hidden->public_id}/contacts")->assertNotFound();
});

it('makes a company a client on its first invoice, accepted quote, signed contract or mission', function (Closure $event) {
    $company = Company::factory()->create();

    $event($company);

    expect(apiIds($this, '/api/v1/companies'))->toBe([$company->public_id]);
})->with([
    'issued invoice' => [fn (Company $company) => Invoice::factory()->for($company)->issued()->create()],
    'accepted quote' => [fn (Company $company) => SalesDocument::factory()->for($company)->create()
        ->forceFill(['number' => 'TEST-1', 'status' => SalesDocumentStatus::Accepted])->save()],
    'signed contract' => [fn (Company $company) => Contract::factory()->for($company)->signed()->create()],
    'mission' => [fn (Company $company) => Mission::factory()->create([
        'company_id' => $company->id, 'sales_document_id' => SalesDocument::factory()->for($company)->create()->id,
    ])],
]);

it('does not make a client of a draft or of a signed non-disclosure agreement', function () {
    $company = Company::factory()->create();
    Invoice::factory()->for($company)->create();
    SalesDocument::factory()->for($company)->create();
    Contract::factory()->for($company)->nda()->signed()->create();

    expect(apiIds($this, '/api/v1/companies'))->toBe([]);
});

it('returns what changed since a date, including the records of a newly shared company', function () {
    $old = Company::factory()->create(['api_sharing' => 'always']);
    $late = Company::factory()->create();
    $contact = Contact::factory()->for($late)->create();

    $this->travelTo('2026-11-01 09:00:00');
    $since = urlencode(now()->toIso8601String());
    expect(apiIds($this, "/api/v1/companies?updated_since={$since}"))->toBe([]);

    Invoice::factory()->for($late)->issued()->create();

    expect(apiIds($this, "/api/v1/companies?updated_since={$since}"))->toBe([$late->public_id])
        ->and(apiIds($this, "/api/v1/contacts?updated_since={$since}"))->toBe([$contact->public_id])
        ->and(apiIds($this, '/api/v1/companies?updated_since=2026-09-01'))->toEqualCanonicalizing([$old->public_id, $late->public_id]);
});

it('paginates with a cursor', function () {
    $companies = Company::factory()->count(5)->create(['api_sharing' => 'always']);
    $seen = [];
    $url = '/api/v1/companies?per_page=2';

    do {
        $response = $this->withToken($this->plain)->getJson($url)->assertOk();
        $seen = [...$seen, ...array_column($response->json('data'), 'id')];
        $cursor = $response->json('meta.next_cursor');
        $url = '/api/v1/companies?per_page=2&cursor='.$cursor;
    } while ($cursor !== null);

    expect($seen)->toBe($companies->pluck('public_id')->all());
});

it('rejects invalid parameters in JSON', function (string $query) {
    $this->withToken($this->plain)->get('/api/v1/companies?'.$query)
        ->assertUnprocessable()->assertJsonPath('error.code', 'invalid_parameter');
})->with(['updated_since=2026-01-01T99:99Z', 'updated_since=2026-01-01T10:00%2B99:99', 'updated_since=yesterday', 'updated_since[]=1', 'updated_since=2026-13-45', 'per_page=0', 'per_page=201', 'cursor=garbage', 'cursor[]=1']);

it('shows a deleted company, and takes it back when restored', function () {
    [$company] = apiFullCompany();

    $company->delete();

    expect(apiIds($this, '/api/v1/companies'))->toBe([])
        ->and(apiIds($this, '/api/v1/contacts'))->toBe([])
        ->and(apiIds($this, '/api/v1/missions'))->toBe([]);
    $this->withToken($this->plain)->getJson("/api/v1/companies/{$company->public_id}")->assertNotFound();
    $this->withToken($this->plain)->getJson('/api/v1/deletions')->assertOk()
        ->assertJsonPath('data.0.type', 'company')
        ->assertJsonPath('data.0.id', $company->public_id)
        ->assertJsonPath('data.0.reason', 'deleted');

    $company->restore();

    $this->withToken($this->plain)->getJson('/api/v1/deletions')->assertJsonCount(0, 'data');
    expect(apiIds($this, '/api/v1/companies'))->toBe([$company->public_id]);
});

it('shows a company withdrawn from sharing', function () {
    $company = Company::factory()->create(['api_sharing' => 'always']);

    $company->update(['api_sharing' => 'never']);

    $this->withToken($this->plain)->getJson('/api/v1/deletions')->assertJsonPath('data.0.reason', 'withdrawn');
});

it('shows deleted contacts and missions, even after a final deletion', function () {
    [$company, $contact, , $mission] = apiFullCompany();
    $other = Contact::factory()->for($company)->create();

    $contact->delete();
    $other->forceDelete();
    $mission->delete();

    $removed = collect($this->withToken($this->plain)->getJson('/api/v1/deletions')->json('data'));
    expect($removed->pluck('id')->all())->toEqualCanonicalizing([$contact->public_id, $other->public_id, $mission->public_id])
        ->and(array_keys($removed->first()))->toBe(['type', 'id', 'reason', 'removed_at']);
});

it('says nothing about records of a company that was never shared', function () {
    $prospect = Company::factory()->create();
    Contact::factory()->for($prospect)->create()->delete();
    $prospect->delete();

    $this->withToken($this->plain)->getJson('/api/v1/deletions')->assertJsonCount(0, 'data');
});

it('limits deletions to the permissions of the token, and filters them by date', function () {
    [$company, $contact] = apiFullCompany();
    $contact->delete();
    $this->travelTo('2026-11-01 09:00:00');
    $company->delete();
    [, $plain] = apiToken([ApiAbility::Contacts]);

    $types = array_column($this->withToken($plain)->getJson('/api/v1/deletions')->json('data'), 'type');
    expect($types)->toBe(['contact', 'company']);
    $this->withToken($this->plain)->getJson('/api/v1/deletions?updated_since=2026-10-15')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'company');
});

it('keeps an anonymised contact listed, without name or address', function () {
    [, $contact] = apiFullCompany();
    $this->travelTo('2026-11-01 09:00:00');

    app(AnonymizeContact::class)->handle($contact);

    $response = $this->withToken($this->plain)->getJson('/api/v1/contacts?updated_since=2026-10-15')->assertOk();
    $response->assertJsonPath('data.0.id', $contact->public_id)
        ->assertJsonPath('data.0.first_name', null)
        ->assertJsonPath('data.0.last_name', null)
        ->assertJsonPath('data.0.job_title', null)
        ->assertJsonPath('data.0.email', null);
    expect($response->json('data.0.anonymized_at'))->not->toBeNull()
        ->and($response->getContent())->not->toContain('samia')->not->toContain('Haddad');
});

it('describes every returned field in the OpenAPI file, and no other', function () {
    apiFullCompany();
    $spec = (string) file_get_contents(base_path('docs/openapi.yaml'));

    $quote = SalesDocument::query()->firstOrFail();
    $invoice = Invoice::factory()->for($quote->company)->create();

    $payment = Payment::factory()->create(['invoice_id' => Invoice::factory()->for($quote->company)->issued()->create()->id]);
    CreditNote::factory()->create(['invoice_id' => $payment->invoice_id]);
    $id = fn (string $path): string => $path.'/'.$this->withToken($this->plain)->getJson('/api/v1/'.$path)->json('data.0.id');

    foreach (['Company' => 'companies', 'CompanyDetails' => $id('companies').'/details', 'Contact' => 'contacts', 'ContactDetails' => $id('contacts').'/details', 'Contract' => 'contracts', 'ContractDetails' => $id('contracts'), 'Payment' => 'payments', 'CreditNote' => 'credit-notes', 'Mission' => 'missions', 'MissionDetails' => $id('missions').'/details', 'Quote' => 'quotes', 'QuoteDetails' => "quotes/{$quote->public_id}", 'Invoice' => 'invoices', 'InvoiceDetails' => "invoices/{$invoice->public_id}", 'Task' => 'missions/'.MissionTask::factory()->for(Mission::query()->sole())->create()->mission->public_id.'/tasks', 'Status' => 'status'] as $schema => $path) {
        $data = $this->withToken($this->plain)->getJson('/api/v1/'.$path)->json('data');
        preg_match('/^    '.$schema.':\n(?:      .*\n)*?      properties:\n((?:        .*\n)+)/m', $spec, $block);
        preg_match_all('/^        (\w+):/m', $block[1] ?? '', $documented);

        expect($documented[1])->toBe(array_keys($data[0] ?? $data), $schema);
    }
});

it('adds no empty entry to the activity log when a company becomes a client', function () {
    $company = Company::factory()->create();
    $before = Activity::query()->where('subject_type', $company->getMorphClass())->count();

    Invoice::factory()->for($company)->issued()->create();

    expect($company->fresh()->client_since)->not->toBeNull()
        ->and(Activity::query()->where('subject_type', $company->getMorphClass())->count())->toBe($before);
});

it('tells every token that a company is gone, whatever its permissions', function (ApiAbility $ability) {
    $company = Company::factory()->create(['api_sharing' => 'always']);
    [, $plain] = apiToken([$ability]);

    $company->update(['api_sharing' => 'never']);

    $this->withToken($plain)->getJson('/api/v1/deletions')->assertJsonPath('data.0.type', 'company')
        ->assertJsonPath('data.0.id', $company->public_id);
})->with(ApiAbility::cases());

it('forgets old removals of the records of a company that is shared again', function () {
    $shared = Company::factory()->create(['api_sharing' => 'always']);
    $other = Company::factory()->create(['api_sharing' => 'never']);
    $moved = Contact::factory()->for($shared)->create();
    $moved->update(['company_id' => $other->id]);
    $deleted = Contact::factory()->for($shared)->create();
    $deleted->delete();

    $other->update(['api_sharing' => 'always']);

    expect(apiIds($this, '/api/v1/contacts'))->toBe([$moved->public_id])
        ->and(apiIds($this, '/api/v1/deletions'))->toBe([$deleted->public_id]);
});

it('makes a client of a mission that stops being cancelled, not of a cancelled one', function () {
    $company = Company::factory()->create();
    $mission = Mission::factory()->create([
        'company_id' => $company->id, 'status' => MissionStatus::Cancelled,
        'sales_document_id' => SalesDocument::factory()->for($company)->create()->id,
    ]);
    expect(apiIds($this, '/api/v1/companies'))->toBe([]);

    $mission->fresh()->update(['status' => MissionStatus::Planned]);

    expect(apiIds($this, '/api/v1/companies'))->toBe([$company->public_id]);
});

it('keeps a client shared after its mission is cancelled or deleted, until the owner says never', function () {
    $company = Company::factory()->create();
    $mission = Mission::factory()->create([
        'company_id' => $company->id, 'sales_document_id' => SalesDocument::factory()->for($company)->create()->id,
    ]);

    $mission->update(['status' => MissionStatus::Cancelled]);
    $mission->delete();
    expect(apiIds($this, '/api/v1/companies'))->toBe([$company->public_id]);

    $company->fresh()->update(['api_sharing' => 'never']);
    expect(apiIds($this, '/api/v1/companies'))->toBe([]);
});
