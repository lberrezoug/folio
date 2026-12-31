<?php

use App\Enums\ApiAbility;
use App\Enums\MissionStatus;
use App\Enums\TaskStatus;
use App\Models\AcceptanceReport;
use App\Models\ApiReference;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use App\Models\TimeEntry;
use App\Settings\ApiSettings;
use App\Support\Api\ApiDeletions;
use App\Support\Api\ApiRevision;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    Mail::fake();
    config(['folio.api.rate_per_minute' => 1000, 'folio.api.writes_per_minute' => 1000]);
    apiEnable();
    [$this->token, $plain] = apiToken([
        ApiAbility::MissionDetails, ApiAbility::MissionWrites, ApiAbility::MissionDeletes, ApiAbility::TaskWrites, ApiAbility::TaskDeletes, ApiAbility::Engagements, ApiAbility::Tasks,
    ]);
    $this->withToken($plain);
    $this->company = Company::factory()->create(['api_sharing' => 'always']);
});

afterEach(fn () => File::delete(config('folio.api.seal_path')));

function missionError(TestResponse $response, int $status, string $code): TestResponse
{
    return $response->assertStatus($status)->assertJsonPath('error.code', $code);
}

function missionRevision(object $test, Mission $mission): string
{
    return $test->getJson("/api/v1/missions/{$mission->public_id}/details")->json('data.revision');
}

it('creates a mission from a quote, with the rules of the panel', function () {
    $contact = Contact::factory()->for($this->company)->create();
    $quote = SalesDocument::factory()->for($this->company)->hasLines(1, ['unit' => 'day', 'unit_price' => '1200.00'])->create(['subject' => 'Overhaul', 'contact_id' => $contact->id]);
    $body = ['company_id' => $this->company->public_id, 'quote_id' => $quote->public_id, 'external_reference' => 'M-1', 'starts_on' => '2026-02-01', 'planned_end_on' => '2026-03-01'];

    $response = $this->postJson('/api/v1/missions', $body)->assertCreated();
    $mission = Mission::query()->sole();

    expect($response->json('data'))->toMatchArray(['id' => $mission->public_id, 'external_reference' => 'M-1'])
        ->and($response->getContent())->not->toContain('1200')
        ->and($mission->title)->toBe('Overhaul')
        ->and($mission->status)->toBe(MissionStatus::Planned)
        ->and($mission->contact_id)->toBe($contact->id)
        ->and((string) $mission->daily_rate)->toBe('1200.00')
        ->and($mission->api_token_name)->toBe('Test client')
        ->and($this->company->fresh()->client_since)->not->toBeNull();

    $this->getJson("/api/v1/missions/{$mission->public_id}/details")->assertOk()
        ->assertJsonPath('data.quote_id', $quote->public_id)->assertJsonPath('data.contact_id', $contact->public_id)->assertJsonPath('data.contract_id', null)
        ->assertJsonPath('data.daily_rate', '1200.00')->assertJsonPath('data.time_minutes', 0)->assertJsonPath('data.revision', $response->json('data.revision'));

    $this->postJson('/api/v1/missions', [...$body, 'title' => 'Other'])->assertOk()->assertJsonPath('data.id', $mission->public_id);
    expect(Mission::query()->count())->toBe(1);

    $mission->delete();
    missionError($this->postJson('/api/v1/missions', $body), 410, 'draft_deleted');
});

it('creates a mission from a contract, and refuses what the panel refuses', function () {
    $contract = Contract::factory()->for($this->company)->create();
    $addendum = Contract::factory()->for($this->company)->create(['type' => 'addendum', 'parent_id' => $contract->id]);
    $foreign = SalesDocument::factory()->create();
    $body = ['company_id' => $this->company->public_id, 'external_reference' => 'M-1'];

    $response = missionError($this->postJson('/api/v1/missions', $body), 422, 'invalid_parameter');
    expect($response->json('error.message'))->toContain('quote_id');
    missionError($this->postJson('/api/v1/missions', [...$body, 'quote_id' => $foreign->public_id]), 422, 'invalid_parameter');
    missionError($this->postJson('/api/v1/missions', [...$body, 'contract_id' => $addendum->public_id]), 409, 'invalid_state');
    missionError($this->postJson('/api/v1/missions', [...$body, 'contract_id' => $contract->public_id, 'starts_on' => '2026-02-02', 'planned_end_on' => '2026-02-01']), 422, 'invalid_parameter');
    missionError($this->postJson('/api/v1/missions', [...$body, 'contract_id' => $contract->public_id, 'daily_rate' => '0.00']), 422, 'invalid_parameter');
    missionError($this->postJson('/api/v1/missions', [...$body, 'company_id' => Company::factory()->create(['api_sharing' => 'never'])->public_id, 'contract_id' => $contract->public_id]), 404, 'not_found');
    expect(Mission::query()->count())->toBe(0)->and(ApiReference::query()->count())->toBe(0);

    $this->postJson('/api/v1/missions', [...$body, 'contract_id' => $contract->public_id, 'title' => 'Support'])->assertCreated();
    expect(Mission::query()->sole()->contract_id)->toBe($contract->id)->and(Mission::query()->sole()->title)->toBe('Support');
});

it('does not give the reference of a prepared mission to another one', function () {
    [, $drafts] = apiToken([ApiAbility::Drafts, ApiAbility::MissionWrites]);
    $quote = SalesDocument::factory()->for($this->company)->hasLines(1)->create();
    $this->withToken($drafts)->postJson("/api/v1/quotes/{$quote->public_id}/mission", ['title' => 'x', 'external_reference' => 'M-1', 'tasks' => ['a']])->assertCreated();

    missionError($this->postJson('/api/v1/missions', ['company_id' => $this->company->public_id, 'quote_id' => $quote->public_id, 'external_reference' => 'M-1']), 409, 'reference_conflict');
    expect(Mission::query()->count())->toBe(0);
});

it('changes a mission created by hand, without losing a change made in Folio', function () {
    $mission = Mission::factory()->for($this->company)->create(['title' => 'By hand', 'starts_on' => '2026-02-01', 'planned_end_on' => null, 'daily_rate' => null]);
    $url = "/api/v1/missions/{$mission->public_id}";
    $revision = missionRevision($this, $mission);

    $next = $this->patchJson($url, ['revision' => $revision, 'title' => 'New', 'status' => 'in_progress', 'planned_end_on' => '2026-03-01', 'daily_rate' => '900.50'])->assertOk()->json('data.revision');
    $mission->refresh();
    expect($mission->title)->toBe('New')->and($mission->status)->toBe(MissionStatus::InProgress)
        ->and((string) $mission->daily_rate)->toBe('900.50')->and($next)->not->toBe($revision)
        ->and(Activity::query()->where('event', 'api record changed')->sole()->properties['fields'])->toEqualCanonicalizing(['title', 'status', 'planned_end_on', 'daily_rate']);

    missionError($this->patchJson($url, ['revision' => $revision, 'title' => 'Late']), 409, 'changed_since');
    missionError($this->patchJson($url, ['revision' => $next, 'planned_end_on' => '2026-01-01']), 422, 'invalid_parameter');
    missionError($this->patchJson($url, ['revision' => $next, 'title' => null]), 422, 'invalid_parameter');
    missionError($this->patchJson($url, ['revision' => $next, 'company_id' => 'x']), 422, 'invalid_parameter');
    missionError($this->patchJson($url, ['title' => 'x']), 422, 'invalid_parameter');
    expect($mission->fresh()->title)->toBe('New');

    $this->patchJson($url, ['revision' => $next, 'status' => 'closed', 'ended_on' => '2026-02-20', 'daily_rate' => null])->assertOk();
    expect($mission->fresh()->ended_on->toDateString())->toBe('2026-02-20')->and($mission->fresh()->daily_rate)->toBeNull();
});

it('deletes a mission with its tasks and its time, and says how much', function () {
    $quote = SalesDocument::factory()->for($this->company)->create();
    $mission = Mission::factory()->for($this->company)->for($quote, 'quote')->create();
    MissionTask::factory()->for($mission)->create();
    TimeEntry::factory()->for($mission)->create(['minutes' => 90]);
    $url = "/api/v1/missions/{$mission->public_id}";
    $revision = missionRevision($this, $mission);

    missionError($this->deleteJson($url), 422, 'invalid_parameter');
    missionError($this->deleteJson($url.'?revision='.str_repeat('0', 32)), 409, 'changed_since');
    expect(ApiToken::query()->find($this->token->id)->actions_count)->toBe(0);

    $this->deleteJson($url.'?revision='.$revision)->assertOk()
        ->assertExactJson(['data' => ['id' => $mission->public_id, 'status' => 'deleted', 'deleted_minutes' => 90]]);

    expect(Mission::query()->count())->toBe(0)->and(MissionTask::query()->count())->toBe(0)->and(TimeEntry::query()->count())->toBe(0)
        ->and($quote->fresh())->not->toBeNull()
        ->and(ApiToken::query()->find($this->token->id)->actions_count)->toBe(1)
        ->and(Activity::query()->where('event', 'api mission deleted')->sole()->properties->only(['mission', 'minutes'])->all())->toEqual(['mission' => $mission->title, 'minutes' => 90]);
    missionError($this->deleteJson($url.'?revision='.$revision), 404, 'not_found');
    expect($this->getJson('/api/v1/deletions')->json('data.*.type'))->toBe(['mission']);
});

it('keeps a mission that something came out of', function (string $model) {
    $mission = Mission::factory()->for($this->company)->create();
    $model::factory()->create(['mission_id' => $mission->id, ...($model === Invoice::class ? ['company_id' => $this->company->id] : [])]);

    missionError($this->deleteJson("/api/v1/missions/{$mission->public_id}?revision=".missionRevision($this, $mission)), 409, 'invalid_state');

    expect($mission->fresh())->not->toBeNull()->and(ApiToken::query()->find($this->token->id)->actions_count)->toBe(0);
})->with(['report' => [AcceptanceReport::class], 'invoice' => [Invoice::class]]);

it('deletes a task, keeps its time and tells the clients', function () {
    $mission = Mission::factory()->for($this->company)->create();
    [$task, $manual] = MissionTask::factory()->count(2)->for($mission)->create();
    $entry = TimeEntry::factory()->for($mission)->create(['mission_task_id' => $task->id]);

    $this->deleteJson("/api/v1/tasks/{$task->public_id}")->assertOk()->assertExactJson(['data' => ['id' => $task->public_id, 'status' => 'deleted']]);
    // By hand, from a list: told as well.
    $mission->tasks()->get()->each->delete();

    expect($entry->fresh()->mission_task_id)->toBeNull()
        ->and($this->getJson('/api/v1/deletions')->json('data.*.id'))->toEqualCanonicalizing([$task->public_id, $manual->public_id])
        ->and($this->getJson('/api/v1/deletions')->json('data.0.type'))->toBe('task');
    missionError($this->deleteJson("/api/v1/tasks/{$task->public_id}"), 404, 'not_found');
    missionError($this->deleteJson('/api/v1/tasks/x'), 404, 'not_found');

    $closed = MissionTask::factory()->for(Mission::factory()->for($this->company)->create(['status' => MissionStatus::Closed]))->create();
    missionError($this->deleteJson("/api/v1/tasks/{$closed->public_id}"), 409, 'invalid_state');
    $private = MissionTask::factory()->for(Mission::factory()->for(Company::factory()->create(['api_sharing' => 'never'])))->create();
    missionError($this->deleteJson("/api/v1/tasks/{$private->public_id}"), 404, 'not_found');
});

it('stops deleting at the daily limit', function () {
    $settings = app(ApiSettings::class);
    $settings->daily_actions = 1;
    $settings->save();
    [$first, $second] = MissionTask::factory()->count(2)->for(Mission::factory()->for($this->company))->create();

    $this->deleteJson("/api/v1/tasks/{$first->public_id}")->assertOk();
    missionError($this->deleteJson("/api/v1/tasks/{$second->public_id}"), 429, 'daily_limit');

    expect($second->fresh())->not->toBeNull();
});

it('puts the tasks in order, on a mission created or prepared', function () {
    $mission = Mission::factory()->for($this->company)->create();
    $tasks = collect(['A', 'B', 'C'])->map(fn (string $title, int $i) => MissionTask::factory()->for($mission)->create(['title' => $title, 'position' => $i, 'status' => TaskStatus::Doing]));
    $url = "/api/v1/missions/{$mission->public_id}/tasks";
    $order = [$tasks[2]->public_id, $tasks[0]->public_id, $tasks[1]->public_id];

    $this->patchJson($url, ['tasks' => $order])->assertOk()->assertJsonPath('data.0', ['id' => $order[0], 'title' => 'C', 'external_reference' => null, 'status' => 'doing']);
    expect($mission->tasks()->pluck('title')->all())->toBe(['C', 'A', 'B']);

    missionError($this->patchJson($url, ['tasks' => array_slice($order, 1)]), 409, 'changed_since');
    missionError($this->patchJson($url, ['tasks' => [$order[0], $order[1], (string) Str::uuid()]]), 409, 'changed_since');
    missionError($this->patchJson($url, ['tasks' => [$order[0], $order[1], $order[1]]]), 422, 'invalid_parameter');
    expect($mission->tasks()->pluck('title')->all())->toBe(['C', 'A', 'B']);

    $prepared = PreparedMission::factory()->for(SalesDocument::factory()->for($this->company), 'quote')
        ->create(['tasks' => [['id' => $a = (string) Str::uuid(), 'title' => 'First'], ['id' => $b = (string) Str::uuid(), 'title' => 'Second', 'token' => 'x']]]);
    $this->patchJson("/api/v1/missions/{$prepared->public_id}/tasks", ['tasks' => [$b, $a]])->assertOk();
    expect($prepared->fresh()->tasks)->toBe([['id' => $b, 'title' => 'Second', 'token' => 'x'], ['id' => $a, 'title' => 'First']]);
});

it('needs one permission for each', function () {
    $mission = Mission::factory()->for($this->company)->create();
    $task = MissionTask::factory()->for($mission)->create();
    [, $plain] = apiToken(array_values(array_filter(ApiAbility::cases(), fn (ApiAbility $ability): bool => ! in_array($ability, [
        ApiAbility::MissionDetails, ApiAbility::MissionWrites, ApiAbility::MissionDeletes, ApiAbility::TaskDeletes, ApiAbility::TaskWrites,
    ], true))));
    $this->withToken($plain);
    $url = "/api/v1/missions/{$mission->public_id}";

    foreach ([$this->getJson($url.'/details'), $this->postJson('/api/v1/missions', []), $this->patchJson($url, []), $this->deleteJson($url), $this->patchJson($url.'/tasks', []), $this->deleteJson("/api/v1/tasks/{$task->public_id}")] as $response) {
        missionError($response, 403, 'missing_permission');
    }
    expect($this->getJson($url)->assertOk()->json('data'))->not->toHaveKey('daily_rate');
});

it('hides the missions of a company that is not shared', function () {
    $mission = Mission::factory()->for(Company::factory()->create(['api_sharing' => 'never']))->create();
    $url = "/api/v1/missions/{$mission->public_id}";
    $revision = str_repeat('0', 32);

    foreach ([$this->getJson($url.'/details'), $this->patchJson($url, ['revision' => $revision, 'title' => 'x']), $this->deleteJson($url.'?revision='.$revision), $this->patchJson($url.'/tasks', ['tasks' => [(string) Str::uuid()]])] as $response) {
        missionError($response, 404, 'not_found');
    }
});

it('deletes nothing of a company withdrawn from sharing in the meantime', function () {
    $mission = Mission::factory()->for($this->company)->create();
    $task = MissionTask::factory()->for($mission)->create();
    $this->company->update(['api_sharing' => 'never']);

    expect(fn () => app(ApiDeletions::class)->mission($this->token, $mission, ApiRevision::of($mission->fresh())))->toThrow(HttpResponseException::class)
        ->and(fn () => app(ApiDeletions::class)->task($this->token, $task))->toThrow(HttpResponseException::class)
        ->and($mission->fresh())->not->toBeNull()->and($task->fresh())->not->toBeNull();
});
