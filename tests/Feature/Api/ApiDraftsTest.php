<?php

use App\Actions\Missions\CreateMission;
use App\Actions\Missions\CreatePreparedMission;
use App\Actions\Sales\AcceptQuote;
use App\Actions\Sales\IssueSalesDocument;
use App\Actions\Sales\RefuseQuote;
use App\Enums\ApiAbility;
use App\Enums\MissionStatus;
use App\Enums\SalesDocumentStatus;
use App\Enums\TaskStatus;
use App\Models\ApiReference;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    config(['folio.api.rate_per_minute' => 1000, 'folio.api.writes_per_minute' => 1000]);
    apiEnable();
    [$this->token, $plain] = apiToken([ApiAbility::Drafts]);
    $this->withToken($plain);
    $this->company = Company::factory()->create(['api_sharing' => 'always']);
});

afterEach(fn () => File::delete(config('folio.api.seal_path')));

/** @return array<string, mixed> */
function draftQuoteBody(Company $company, array $overrides = []): array
{
    return [
        'company_id' => $company->public_id,
        'subject' => 'Network overhaul',
        'external_reference' => 'REF-1',
        'lines' => [
            ['label' => 'Survey', 'description' => "On site\nTwo rooms", 'quantity' => '2.5', 'unit' => 'day', 'unit_price' => '1000.10'],
            ['label' => 'Report', 'quantity' => '1', 'unit' => 'flat'],
        ],
        ...$overrides,
    ];
}

/** @return array<string, mixed> */
function draftMissionBody(array $overrides = []): array
{
    return ['title' => 'Overhaul', 'external_reference' => 'M-1', 'tasks' => ['Survey', 'Report'], ...$overrides];
}

function draftAccept(SalesDocument $quote): void
{
    $quote->refresh()->lines()->whereNull('unit_price')->get()->each(fn ($line) => $line->document()->associate($quote)->fill(['unit_price' => '10.00'])->save());
    app(IssueSalesDocument::class)->handle($quote->refresh());
    app(AcceptQuote::class)->handle($quote, 'signed-quotes/x.pdf');
}

function draftError(TestResponse $response, int $status, string $code): void
{
    $response->assertStatus($status)->assertJsonPath('error.code', $code);
}

it('creates a draft quote, totals computed by Folio, no amount in the answer', function () {
    $response = $this->postJson('/api/v1/quotes', draftQuoteBody($this->company))->assertCreated();
    $quote = SalesDocument::query()->sole();

    expect($response->json('data'))->toMatchArray([
        'id' => $quote->public_id, 'company_id' => $this->company->public_id, 'subject' => 'Network overhaul',
        'status' => 'draft', 'external_reference' => 'REF-1', 'mission' => null,
    ])
        ->and($response->json('data.url'))->toEndWith('/app/devis/'.$quote->id)
        ->and($response->getContent())->not->toContain('1000')->not->toContain('2500')
        ->and($quote->status)->toBe(SalesDocumentStatus::Draft)
        ->and($quote->number)->toBeNull()
        ->and($quote->api_token_name)->toBe('Test client')
        ->and($quote->payment_terms)->not->toBeNull()
        ->and((string) $quote->total)->toBe('2500.25')
        ->and($quote->lines[0]->description)->toBe("Survey\nOn site\nTwo rooms")
        ->and($quote->lines[1]->unit_price)->toBeNull()
        ->and(fn () => app(IssueSalesDocument::class)->handle($quote))->toThrow(RuntimeException::class);

    $entry = Activity::query()->where('event', 'api draft created')->sole();
    expect($entry->subject_id)->toBe($quote->id)
        ->and($entry->properties['token'])->toBe('Test client')
        ->and($entry->causer_id)->toBeNull();
});

it('returns the existing draft when the same request is repeated, unchanged', function () {
    $first = $this->postJson('/api/v1/quotes', draftQuoteBody($this->company))->assertCreated()->json('data.id');

    $again = $this->postJson('/api/v1/quotes', draftQuoteBody($this->company, ['subject' => 'Something else']))->assertOk();

    expect($again->json('data.id'))->toBe($first)
        ->and($again->json('data.subject'))->toBe('Network overhaul')
        ->and(SalesDocument::query()->count())->toBe(1);

    // Once issued: still returned, never changed.
    SalesDocument::query()->sole()->lines()->whereNull('unit_price')->first()->update(['unit_price' => '1.00']);
    app(IssueSalesDocument::class)->handle(SalesDocument::query()->sole());
    $this->postJson('/api/v1/quotes', draftQuoteBody($this->company, ['subject' => 'Other']))->assertOk()->assertJsonPath('data.status', 'sent');
    expect(SalesDocument::query()->sole()->subject)->toBe('Network overhaul');
});

it('recognises the reference with another token', function () {
    $first = $this->postJson('/api/v1/quotes', draftQuoteBody($this->company))->json('data.id');
    [, $plain] = apiToken([ApiAbility::Drafts]);

    $this->withToken($plain)->postJson('/api/v1/quotes', draftQuoteBody($this->company))->assertOk()->assertJsonPath('data.id', $first);
});

it('refuses a reference used for another company, or whose draft was deleted', function () {
    $this->postJson('/api/v1/quotes', draftQuoteBody($this->company));
    $other = Company::factory()->create(['api_sharing' => 'always']);

    draftError($this->postJson('/api/v1/quotes', draftQuoteBody($other)), 409, 'reference_conflict');

    SalesDocument::query()->sole()->delete();

    draftError($this->postJson('/api/v1/quotes', draftQuoteBody($this->company)), 410, 'draft_deleted');
    expect(SalesDocument::query()->count())->toBe(0);
});

it('answers the same 404 for a company that is not shared, deleted or unknown', function () {
    $deleted = Company::factory()->create(['api_sharing' => 'always']);
    $deleted->delete();
    $answers = [];

    foreach ([Company::factory()->create()->public_id, Company::factory()->create(['api_sharing' => 'never'])->public_id, $deleted->public_id, (string) Str::uuid(), 'x'] as $id) {
        $response = $this->postJson('/api/v1/quotes', draftQuoteBody($this->company, ['company_id' => $id]))->assertNotFound();
        $answers[] = $response->getContent();
    }

    expect(array_unique($answers))->toHaveCount(1)
        ->and(SalesDocument::query()->count())->toBe(0)
        ->and(ApiReference::query()->count())->toBe(0);
});

it('lets only a token with the write permission write', function () {
    $quote = SalesDocument::factory()->for($this->company)->create();
    $task = MissionTask::factory()->for(Mission::factory()->for($this->company))->create();

    $before = SalesDocument::query()->count();

    foreach (ApiAbility::cases() as $ability) {
        if ($ability->writes()) {
            continue;
        }

        [, $plain] = apiToken([$ability]);
        $this->withToken($plain);
        draftError($this->postJson('/api/v1/quotes', draftQuoteBody($this->company)), 403, 'missing_permission');
        draftError($this->postJson("/api/v1/quotes/{$quote->public_id}/mission", draftMissionBody()), 403, 'missing_permission');
        draftError($this->patchJson("/api/v1/tasks/{$task->public_id}", ['status' => 'done']), 403, 'missing_permission');
    }

    expect(SalesDocument::query()->count())->toBe($before)->and(PreparedMission::query()->count())->toBe(0);
});

it('does not read anything with the write permission alone', function () {
    foreach (['quotes', 'missions', 'companies', 'contacts', 'contracts'] as $list) {
        $this->getJson('/api/v1/'.$list)->assertForbidden();
    }
});

it('has no other write route', function () {
    $quote = SalesDocument::factory()->for($this->company)->create();

    foreach (['putJson', 'patchJson', 'deleteJson', 'postJson'] as $method) {
        $this->{$method}("/api/v1/quotes/{$quote->public_id}")->assertNotFound();
        $this->{$method}("/api/v1/quotes/{$quote->public_id}/nothing")->assertNotFound();
    }
    $this->deleteJson('/api/v1/tasks/'.Str::uuid())->assertForbidden();
});

it('validates a quote strictly', function (array $overrides, string $field) {
    $response = $this->postJson('/api/v1/quotes', draftQuoteBody($this->company, $overrides));

    draftError($response, 422, 'invalid_parameter');
    expect($response->json('error.message'))->toContain($field)
        ->and(SalesDocument::query()->count())->toBe(0);
})->with(function () {
    $line = fn (array $change): array => ['lines' => [[...['label' => 'A', 'quantity' => '1', 'unit' => 'flat'], ...$change]]];

    return [
        'unknown field' => [['status' => 'accepted'], 'unknown field'],
        'unknown line field' => [$line(['total' => '5']), 'lines.0 has an unknown field'],
        'no company' => [['company_id' => null], 'company_id'],
        'no subject' => [['subject' => '  '], 'subject'],
        'long subject' => [['subject' => str_repeat('a', 256)], 'subject'],
        'subject on two lines' => [['subject' => "a\nb"], 'subject'],
        'reversed text' => [['subject' => "a\u{202E}b"], 'subject'],
        'template mark in the subject' => [['subject' => 'Hi {{ devis.total }}'], 'subject'],
        'template mark in a description' => [$line(['description' => '{% for x in y %}']), 'lines.0.description'],
        'subject as a list' => [['subject' => ['a']], 'subject'],
        'no reference' => [['external_reference' => ''], 'external_reference'],
        'reference with a space' => [['external_reference' => 'a b'], 'external_reference'],
        'long reference' => [['external_reference' => str_repeat('a', 101)], 'external_reference'],
        'no line' => [['lines' => []], 'lines'],
        'too many lines' => [['lines' => array_fill(0, 101, ['label' => 'A', 'quantity' => '1', 'unit' => 'flat'])], 'lines'],
        'line as text' => [['lines' => ['x']], 'lines.0'],
        'long description' => [$line(['description' => str_repeat('a', 2001)]), 'lines.0.description'],
        'unknown unit' => [$line(['unit' => 'box']), 'lines.0.unit'],
        'quantity as a number' => [$line(['quantity' => 1.5]), 'lines.0.quantity'],
        'zero quantity' => [$line(['quantity' => '0.00']), 'lines.0.quantity'],
        'three decimals' => [$line(['quantity' => '1.005']), 'lines.0.quantity'],
        'price as a number' => [$line(['unit_price' => 1000]), 'lines.0.unit_price'],
        'negative price' => [$line(['unit_price' => '-1']), 'lines.0.unit_price'],
        'price with an exponent' => [$line(['unit_price' => '1e5']), 'lines.0.unit_price'],
        'total too large' => [$line(['quantity' => '99999999', 'unit_price' => '999999999999']), 'lines'],
    ];
});

it('refuses a body that is not JSON, too large or malformed', function () {
    draftError($this->post('/api/v1/quotes', ['subject' => 'x']), 415, 'unsupported_media_type');
    draftError($this->call('POST', '/api/v1/quotes', server: $this->transformHeadersToServerVars(['Content-Type' => 'application/json']), content: '{"a":'), 422, 'invalid_parameter');
    draftError($this->postJson('/api/v1/quotes', [['a' => 1]]), 422, 'invalid_parameter');
    config(['folio.api.max_body_bytes' => 100]);
    draftError($this->postJson('/api/v1/quotes', draftQuoteBody($this->company)), 413, 'payload_too_large');
});

it('limits the writes of a token apart from its reads', function () {
    config(['folio.api.writes_per_minute' => 2]);
    [$token, $plain] = apiToken();
    $this->withToken($plain);

    $this->postJson('/api/v1/quotes', draftQuoteBody($this->company))->assertCreated();
    $this->postJson('/api/v1/quotes', draftQuoteBody($this->company))->assertOk();
    $this->postJson('/api/v1/quotes', draftQuoteBody($this->company))->assertTooManyRequests()->assertHeader('Retry-After');
    $this->getJson('/api/v1/quotes')->assertOk();

    RateLimiter::clear('api-write:'.$token->id);
    $this->postJson('/api/v1/quotes', draftQuoteBody($this->company))->assertOk();
});

it('prepares a mission, then creates it when the quote is accepted', function () {
    $quoteId = $this->postJson('/api/v1/quotes', draftQuoteBody($this->company))->json('data.id');
    $client = $this->company->fresh()->client_since;
    $response = $this->postJson("/api/v1/quotes/{$quoteId}/mission", draftMissionBody())->assertCreated();
    $quote = SalesDocument::query()->sole();
    $taskId = $response->json('data.tasks.0.id');

    expect($response->json('data'))->toMatchArray(['quote_id' => $quoteId, 'title' => 'Overhaul', 'state' => 'prepared', 'external_reference' => 'M-1'])
        ->and($response->json('data.tasks.0'))->toMatchArray(['title' => 'Survey', 'status' => 'todo'])
        ->and(Mission::query()->count())->toBe(0)
        ->and($client)->toBeNull()
        ->and($this->company->fresh()->client_since)->toBeNull();
    draftError($this->patchJson("/api/v1/tasks/{$taskId}", ['status' => 'doing']), 409, 'invalid_state');

    draftAccept($quote);

    $mission = Mission::query()->sole();
    expect($mission->public_id)->toBe($response->json('data.id'))
        ->and($mission->title)->toBe('Overhaul')
        ->and($mission->status)->toBe(MissionStatus::Planned)
        ->and($mission->api_token_name)->toBe('Test client')
        ->and((string) $mission->daily_rate)->toBe('1000.10')
        ->and($mission->tasks->pluck('title')->all())->toBe(['Survey', 'Report'])
        ->and($mission->tasks[0]->public_id)->toBe($taskId)
        ->and(PreparedMission::query()->count())->toBe(0);

    $again = $this->postJson("/api/v1/quotes/{$quoteId}/mission", draftMissionBody())->assertOk();
    expect($again->json('data.id'))->toBe($mission->public_id)->and($again->json('data.state'))->toBe('created');

    $this->patchJson("/api/v1/tasks/{$taskId}", ['status' => 'done'])->assertOk()
        ->assertJsonPath('data.status', 'done')->assertJsonPath('data.done_on', now()->toDateString());
});

it('creates the mission at once on a quote already accepted', function () {
    $quote = SalesDocument::factory()->for($this->company)->hasLines(1)->accepted()->create();

    $this->postJson("/api/v1/quotes/{$quote->public_id}/mission", draftMissionBody())->assertCreated()->assertJsonPath('data.state', 'created');

    expect(Mission::query()->sole()->tasks)->toHaveCount(2);
});

it('does not double a mission created by hand', function () {
    $quote = SalesDocument::factory()->for($this->company)->hasLines(1)->create();
    $this->postJson("/api/v1/quotes/{$quote->public_id}/mission", draftMissionBody())->assertCreated();
    app(CreateMission::class)->handle($this->company, ['title' => 'By hand'], $quote->fresh());

    draftAccept($quote);

    expect(Mission::query()->sole()->title)->toBe('By hand')
        ->and(PreparedMission::query()->count())->toBe(1);
});

it('refuses a second mission, a refused quote and a reference used elsewhere', function () {
    $quote = SalesDocument::factory()->for($this->company)->hasLines(1)->create();
    $other = SalesDocument::factory()->for($this->company)->hasLines(1)->create();
    $url = fn (SalesDocument $quote): string => "/api/v1/quotes/{$quote->public_id}/mission";
    $this->postJson($url($quote), draftMissionBody())->assertCreated();

    draftError($this->postJson($url($quote), draftMissionBody(['external_reference' => 'M-2'])), 409, 'invalid_state');
    draftError($this->postJson($url($other), draftMissionBody()), 409, 'reference_conflict');

    app(IssueSalesDocument::class)->handle($other);
    app(RefuseQuote::class)->handle($other);
    draftError($this->postJson($url($other), draftMissionBody(['external_reference' => 'M-3'])), 409, 'invalid_state');

    // A refused request does not use up its reference.
    expect(ApiReference::query()->pluck('reference')->all())->toBe(['M-1']);

    PreparedMission::query()->sole()->delete();
    draftError($this->postJson($url($quote), draftMissionBody()), 410, 'draft_deleted');
});

it('hides proformas and the quotes of companies that are not shared', function () {
    $proforma = SalesDocument::factory()->proforma()->for($this->company)->create();
    $private = SalesDocument::factory()->create();

    foreach ([$proforma->public_id, $private->public_id, 'x'] as $id) {
        $this->postJson("/api/v1/quotes/{$id}/mission", draftMissionBody())->assertNotFound();
    }
});

it('validates a mission strictly', function (array $overrides, string $field) {
    $quote = SalesDocument::factory()->for($this->company)->create();
    $response = $this->postJson("/api/v1/quotes/{$quote->public_id}/mission", draftMissionBody($overrides));

    draftError($response, 422, 'invalid_parameter');
    expect($response->json('error.message'))->toContain($field);
})->with([
    [['title' => ''], 'title'],
    [['tasks' => []], 'tasks'],
    [['tasks' => ['ok', str_repeat('a', 256)]], 'tasks.1'],
    [['tasks' => [['title' => 'x']]], 'tasks.0'],
    [['tasks' => array_fill(0, 101, 'x')], 'tasks'],
    [['daily_rate' => '5'], 'unknown field'],
]);

it('cancels the acceptance when the mission cannot be created', function () {
    $quote = SalesDocument::factory()->for($this->company)->hasLines(1)->create();
    $this->postJson("/api/v1/quotes/{$quote->public_id}/mission", draftMissionBody())->assertCreated();
    app(IssueSalesDocument::class)->handle($quote->refresh());
    Mission::creating(fn () => throw new RuntimeException('forced'));

    expect(fn () => app(AcceptQuote::class)->handle($quote, 'signed-quotes/x.pdf'))->toThrow(RuntimeException::class, 'forced');

    expect($quote->fresh()->status)->toBe(SalesDocumentStatus::Sent)
        ->and(PreparedMission::query()->count())->toBe(1);
    Mission::flushEventListeners();
    Mission::clearBootedModels();
});

it('changes the state of a task only, on a mission of the API only', function () {
    $mission = Mission::factory()->for($this->company)->create();
    $mission->forceFill(['api_token_name' => 'Test client'])->save();
    $task = MissionTask::factory()->for($mission)->create(['title' => 'Survey']);
    $manual = MissionTask::factory()->for(Mission::factory()->for($this->company))->create();
    $private = MissionTask::factory()->for(Mission::factory()->for(Company::factory()->create(['api_sharing' => 'never'])))->create();
    $url = "/api/v1/tasks/{$task->public_id}";

    $this->patchJson($url, ['status' => 'doing'])->assertOk()->assertJsonPath('data.status', 'doing');
    $this->patchJson($url, ['status' => 'doing'])->assertOk();
    expect(Activity::query()->where('event', 'api task changed')->sole()->properties->only(['from', 'to', 'task'])->all())
        ->toEqual(['from' => 'todo', 'to' => 'doing', 'task' => 'Survey']);

    draftError($this->patchJson($url, ['status' => 'cancelled']), 422, 'invalid_parameter');
    draftError($this->patchJson($url, ['status' => 'done', 'title' => 'x']), 422, 'invalid_parameter');
    draftError($this->patchJson("/api/v1/tasks/{$manual->public_id}", ['status' => 'done']), 409, 'invalid_state');
    $this->patchJson("/api/v1/tasks/{$private->public_id}", ['status' => 'done'])->assertNotFound();
    $this->patchJson('/api/v1/tasks/%25', ['status' => 'done'])->assertNotFound();

    $mission->update(['status' => MissionStatus::Closed]);
    draftError($this->patchJson($url, ['status' => 'done']), 409, 'invalid_state');
    expect($task->fresh()->status)->toBe(TaskStatus::Doing)->and($task->fresh()->title)->toBe('Survey');
});

it('answers 409 when the contact of an accepted quote has moved, and keeps the reference free', function () {
    $contact = Contact::factory()->for($this->company)->create();
    $quote = SalesDocument::factory()->for($this->company)->hasLines(1)->accepted()->create(['contact_id' => $contact->id]);
    $contact->update(['company_id' => Company::factory()->create()->id]);

    draftError($this->postJson("/api/v1/quotes/{$quote->public_id}/mission", draftMissionBody()), 409, 'invalid_state');

    expect(ApiReference::query()->count())->toBe(0)->and(PreparedMission::query()->count())->toBe(0);
});

it('creates nothing from a preparation deleted in the meantime', function () {
    $quote = SalesDocument::factory()->for($this->company)->hasLines(1)->accepted()->create();
    $stale = PreparedMission::factory()->for($quote, 'quote')->create();
    PreparedMission::query()->delete();

    expect(app(CreatePreparedMission::class)->handle($stale))->toBeNull()
        ->and(Mission::query()->count())->toBe(0);
});
