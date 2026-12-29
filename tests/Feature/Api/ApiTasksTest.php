<?php

use App\Actions\Sales\AcceptQuote;
use App\Actions\Sales\IssueSalesDocument;
use App\Actions\Sales\RefuseQuote;
use App\Enums\ApiAbility;
use App\Enums\MissionStatus;
use App\Enums\TaskStatus;
use App\Filament\Resources\Missions\Pages\ViewMission;
use App\Filament\Resources\Missions\RelationManagers\TasksRelationManager;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Models\ApiTaskReference;
use App\Models\Company;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    config(['folio.api.rate_per_minute' => 1000, 'folio.api.writes_per_minute' => 1000]);
    apiEnable();
    [, $this->plain] = apiToken([ApiAbility::TaskWrites]);
    $this->withToken($this->plain);
    $this->company = Company::factory()->create(['api_sharing' => 'always']);
    // Created by hand: no token on it.
    $this->mission = Mission::factory()->for($this->company)->create();
    $this->url = "/api/v1/missions/{$this->mission->public_id}/tasks";
});

afterEach(fn () => File::delete(config('folio.api.seal_path')));

/** @return array{tasks: list<array{title: string, external_reference: string}>} */
function taskBody(string ...$titles): array
{
    return ['tasks' => array_map(fn (string $reference, string $title): array => ['title' => $title, 'external_reference' => $reference], array_keys($titles), array_values($titles))];
}

function taskError(TestResponse $response, int $status, string $code): TestResponse
{
    return $response->assertStatus($status)->assertJsonPath('error.code', $code);
}

it('adds tasks to a mission created by hand, after the existing ones', function () {
    MissionTask::factory()->for($this->mission)->create(['title' => 'By hand', 'position' => 4]);

    $response = $this->postJson($this->url, taskBody(A: 'Survey', B: 'Report'))->assertCreated();

    $tasks = $this->mission->tasks()->get();
    expect($tasks->pluck('title')->all())->toBe(['By hand', 'Survey', 'Report'])
        ->and($tasks->pluck('api_token_name')->all())->toBe([null, 'Test client', 'Test client'])
        ->and($response->json('data'))->toBe([
            ['id' => $tasks[1]->public_id, 'title' => 'Survey', 'external_reference' => 'A', 'status' => 'todo'],
            ['id' => $tasks[2]->public_id, 'title' => 'Report', 'external_reference' => 'B', 'status' => 'todo'],
        ])
        ->and($this->mission->fresh()->api_token_name)->toBeNull();

    $entry = Activity::query()->where('event', 'api tasks added')->sole();
    expect($entry->subject_id)->toBe($this->mission->id)
        ->and($entry->properties['token'])->toBe('Test client')
        ->and($entry->properties['tasks'])->toBe(['Survey', 'Report']);
});

it('returns a known task unchanged and adds only the new ones', function () {
    $id = $this->postJson($this->url, taskBody(A: 'Survey'))->json('data.0.id');
    MissionTask::query()->sole()->update(['title' => 'Renamed', 'status' => TaskStatus::Doing]);

    $this->postJson($this->url, taskBody(A: 'Other title'))->assertOk()
        ->assertExactJson(['data' => [['id' => $id, 'title' => 'Renamed', 'external_reference' => 'A', 'status' => 'doing']]]);
    $this->postJson($this->url, taskBody(B: 'Report', A: 'Survey'))->assertCreated()
        ->assertJsonPath('data.0.external_reference', 'B')->assertJsonPath('data.1.id', $id);

    expect($this->mission->tasks()->count())->toBe(2)
        ->and(Activity::query()->where('event', 'api tasks added')->count())->toBe(2);
});

it('says that a task was deleted, without adding it again nor holding the others back', function () {
    $id = $this->postJson($this->url, taskBody(A: 'Survey'))->json('data.0.id');
    MissionTask::query()->sole()->delete();

    $this->postJson($this->url, taskBody(A: 'Survey', B: 'Report'))->assertCreated()
        ->assertJsonPath('data.0', ['id' => $id, 'title' => null, 'external_reference' => 'A', 'status' => 'deleted'])
        ->assertJsonPath('data.1.status', 'todo');
    $this->postJson($this->url, taskBody(A: 'Survey'))->assertOk()->assertJsonPath('data.0.status', 'deleted');
    $this->postJson($this->url, taskBody(A2: 'Survey'))->assertCreated();

    expect($this->mission->tasks()->pluck('title')->all())->toBe(['Report', 'Survey']);
});

it('keeps references apart from one mission to another, and minds capitals', function () {
    $other = Mission::factory()->for($this->company)->create();

    $first = $this->postJson($this->url, taskBody(A: 'One', a: 'Two'))->assertCreated()->json('data');
    $second = $this->postJson("/api/v1/missions/{$other->public_id}/tasks", taskBody(A: 'Three'))->assertCreated()->json('data.0.id');

    expect($first[0]['id'])->not->toBe($first[1]['id'])->and($second)->not->toBe($first[0]['id'])
        ->and($other->tasks()->sole()->title)->toBe('Three');
});

it('adds tasks to a prepared mission, created with it on acceptance', function () {
    $quote = SalesDocument::factory()->for($this->company)->hasLines(1)->create();
    $prepared = PreparedMission::factory()->for($quote, 'quote')->create(['tasks' => [['id' => (string) Str::uuid(), 'title' => 'First']]]);
    $total = (string) $quote->fresh()->total;
    $url = "/api/v1/missions/{$prepared->public_id}/tasks";

    $id = $this->postJson($url, taskBody(A: 'Later'))->assertCreated()->assertJsonPath('data.0.status', 'todo')->json('data.0.id');
    $this->postJson($url, taskBody(A: 'Again'))->assertOk()->assertJsonPath('data.0.title', 'Later');
    taskError($this->patchJson("/api/v1/tasks/{$id}", ['title' => 'x']), 409, 'invalid_state');
    expect((string) $quote->fresh()->total)->toBe($total);

    app(IssueSalesDocument::class)->handle($quote->refresh());
    app(AcceptQuote::class)->handle($quote, 'signed-quotes/x.pdf');

    $mission = Mission::query()->where('public_id', $prepared->public_id)->sole();
    expect($mission->tasks->pluck('title')->all())->toBe(['First', 'Later'])
        ->and($mission->tasks->pluck('api_token_name')->all())->toBe([$prepared->api_token_name, 'Test client']);

    // The reference follows: same task, still not doubled.
    $this->postJson($url, taskBody(A: 'Again'))->assertOk()->assertJsonPath('data.0.id', $id);
    $this->patchJson("/api/v1/tasks/{$id}", ['status' => 'doing'])->assertOk()->assertJsonPath('data.external_reference', 'A');
});

it('gives only the documented fields of a preparation completed later', function () {
    [, $plain] = apiToken([ApiAbility::Drafts]);
    $quote = SalesDocument::factory()->for($this->company)->hasLines(1)->create();
    $body = ['title' => 'Overhaul', 'external_reference' => 'M-1', 'tasks' => ['Survey']];
    $id = $this->withToken($plain)->postJson("/api/v1/quotes/{$quote->public_id}/mission", $body)->assertCreated()->json('data.id');
    $this->withToken($this->plain)->postJson("/api/v1/missions/{$id}/tasks", taskBody(A: 'Later'))->assertCreated();

    $tasks = $this->withToken($plain)->postJson("/api/v1/quotes/{$quote->public_id}/mission", $body)->assertOk()->json('data.tasks');

    expect($tasks)->toHaveCount(2)->and(array_keys($tasks[1]))->toBe(['id', 'title', 'status']);
});

it('refuses to add to a mission closed or cancelled, or whose quote was refused', function (MissionStatus $status) {
    $id = $this->postJson($this->url, taskBody(A: 'Survey'))->json('data.0.id');
    $this->mission->update(['status' => $status]);

    taskError($this->postJson($this->url, taskBody(A: 'Survey', B: 'Report')), 409, 'invalid_state');
    taskError($this->patchJson("/api/v1/tasks/{$id}", ['title' => 'x']), 409, 'invalid_state');
    // Nothing to add: the repeated request is still answered.
    $this->postJson($this->url, taskBody(A: 'Survey'))->assertOk();

    $quote = SalesDocument::factory()->for($this->company)->hasLines(1)->create();
    $prepared = PreparedMission::factory()->for($quote, 'quote')->create();
    app(IssueSalesDocument::class)->handle($quote->refresh());
    app(RefuseQuote::class)->handle($quote);
    taskError($this->postJson("/api/v1/missions/{$prepared->public_id}/tasks", taskBody(A: 'x')), 409, 'invalid_state');

    expect(ApiTaskReference::query()->count())->toBe(1)->and($this->mission->tasks()->sole()->title)->toBe('Survey');
})->with([MissionStatus::Closed, MissionStatus::Cancelled]);

it('answers the same 404 for a mission not shared, deleted or unknown', function () {
    $private = Mission::factory()->for(Company::factory()->create(['api_sharing' => 'never']))->create();
    $hidden = PreparedMission::factory()->for(SalesDocument::factory()->for($private->company), 'quote')->create();
    $this->mission->delete();

    foreach ([$private->public_id, $hidden->public_id, $this->mission->public_id, (string) Str::uuid(), 'x'] as $id) {
        taskError($this->postJson("/api/v1/missions/{$id}/tasks", taskBody(A: 'x')), 404, 'not_found');
    }
    $task = MissionTask::factory()->for($private)->create();
    $this->patchJson("/api/v1/tasks/{$task->public_id}", ['title' => 'x'])->assertNotFound();

    expect(ApiTaskReference::query()->count())->toBe(0);
});

it('validates the tasks strictly and adds none when one is wrong', function (array $body, string $field) {
    $response = taskError($this->postJson($this->url, $body), 422, 'invalid_parameter');

    expect($response->json('error.message'))->toContain($field)->and(MissionTask::query()->count())->toBe(0);
})->with([
    'no list' => [[], 'tasks'],
    'empty' => [['tasks' => []], 'tasks'],
    'texts' => [['tasks' => ['Survey']], 'tasks.0'],
    'too many' => [['tasks' => array_fill(0, 101, ['title' => 'x', 'external_reference' => 'A'])], 'tasks'],
    'unknown field' => [['tasks' => [['title' => 'x', 'external_reference' => 'A', 'status' => 'done']]], 'tasks.0 has an unknown field'],
    'no reference' => [['tasks' => [['title' => 'x']]], 'tasks.0.external_reference'],
    'second title missing' => [['tasks' => [['title' => 'x', 'external_reference' => 'A'], ['external_reference' => 'B']]], 'tasks.1.title'],
    'template mark' => [['tasks' => [['title' => '{{ x }}', 'external_reference' => 'A']]], 'tasks.0.title'],
    'same reference twice' => [['tasks' => [['title' => 'x', 'external_reference' => 'A'], ['title' => 'y', 'external_reference' => 'A']]], 'tasks.1.external_reference'],
]);

it('changes every field of a task written by hand', function () {
    $task = MissionTask::factory()->for($this->mission)->create(['title' => 'By hand']);
    $url = "/api/v1/tasks/{$task->public_id}";

    $this->patchJson($url, ['title' => 'New title', 'due_on' => '2026-02-28'])->assertOk()
        ->assertJsonPath('data.title', 'New title')->assertJsonPath('data.due_on', '2026-02-28')->assertJsonPath('data.status', 'todo')
        ->assertJsonPath('data.external_reference', null);
    $this->patchJson($url, ['status' => 'done', 'done_on' => '2026-02-20'])->assertOk()->assertJsonPath('data.done_on', '2026-02-20');
    $this->patchJson($url, ['done_on' => '2026-02-21'])->assertOk()->assertJsonPath('data.done_on', '2026-02-21');
    $this->patchJson($url, ['status' => 'doing', 'due_on' => null])->assertOk()->assertJsonPath('data.done_on', null)->assertJsonPath('data.due_on', null);
    $this->patchJson($url, ['status' => 'done'])->assertOk()->assertJsonPath('data.done_on', now()->toDateString());

    $entries = Activity::query()->where('event', 'api task edited')->orderBy('id')->get();
    expect($entries)->toHaveCount(5)
        ->and($entries[0]->properties->only(['task', 'from', 'to'])->all())->toEqual([
            'task' => 'By hand', 'from' => ['title' => 'By hand', 'due_on' => null], 'to' => ['title' => 'New title', 'due_on' => '2026-02-28'],
        ])
        ->and($task->fresh()->api_token_name)->toBeNull();

    $this->patchJson($url, ['status' => 'done', 'title' => 'New title'])->assertOk();
    expect(Activity::query()->where('event', 'api task edited')->count())->toBe(5);
});

it('validates a change of task', function (array $body, string $field) {
    $task = MissionTask::factory()->for($this->mission)->create(['title' => 'By hand']);

    $response = taskError($this->patchJson("/api/v1/tasks/{$task->public_id}", $body), 422, 'invalid_parameter');

    expect($response->json('error.message'))->toContain($field)->and($task->fresh()->title)->toBe('By hand');
})->with([
    'nothing' => [[], 'at least one field'],
    'unknown field' => [['title' => 'x', 'position' => 1], 'unknown field'],
    'empty title' => [['title' => null], 'title'],
    'no such state' => [['status' => 'deleted'], 'status'],
    'impossible date' => [['due_on' => '2026-02-30'], 'due_on'],
    'end date of a task not done' => [['title' => 'x', 'done_on' => '2026-02-20'], 'done_on'],
]);

it('needs its own permission, and leaves drafts:write as it was', function () {
    $manual = MissionTask::factory()->for($this->mission)->create();

    [, $drafts] = apiToken([ApiAbility::Drafts]);
    $this->withToken($drafts);
    taskError($this->postJson($this->url, taskBody(A: 'x')), 403, 'missing_permission');
    taskError($this->patchJson("/api/v1/tasks/{$manual->public_id}", ['status' => 'done']), 409, 'invalid_state');
    taskError($this->patchJson("/api/v1/tasks/{$manual->public_id}", ['title' => 'x']), 422, 'invalid_parameter');

    [, $reader] = apiToken([ApiAbility::Tasks]);
    $this->withToken($reader)->patchJson("/api/v1/tasks/{$manual->public_id}", ['title' => 'x'])->assertForbidden();

    [, $both] = apiToken([ApiAbility::Drafts, ApiAbility::TaskWrites]);
    $this->withToken($both)->patchJson("/api/v1/tasks/{$manual->public_id}", ['title' => 'x'])->assertOk();
    $this->withToken($this->plain)->getJson($this->url)->assertForbidden();
});

it('counts as a write', function () {
    config(['folio.api.writes_per_minute' => 1]);

    $this->postJson($this->url, taskBody(A: 'x'))->assertCreated();
    $this->postJson($this->url, taskBody(A: 'x'))->assertTooManyRequests();
});

it('gives the reference when the tasks are read', function () {
    MissionTask::factory()->for($this->mission)->create();
    $this->postJson($this->url, taskBody(A: 'Survey'))->assertCreated();
    [, $reader] = apiToken([ApiAbility::Tasks]);

    expect($this->withToken($reader)->getJson($this->url)->assertOk()->json('data.*.external_reference'))->toBe([null, 'A']);
});

it('shows the token on the task, escaped', function () {
    MissionTask::factory()->for($this->mission)->create(['title' => 'By hand']);
    $this->postJson($this->url, taskBody(A: '<b>Survey</b>'))->assertCreated();
    MissionTask::query()->whereNotNull('api_token_name')->update(['api_token_name' => 'Other <i>program</i>']);
    $quote = SalesDocument::factory()->for($this->company)->hasLines(1)->create();
    PreparedMission::factory()->for($quote, 'quote')->create(['tasks' => [
        ['id' => (string) Str::uuid(), 'title' => 'First'], ['id' => (string) Str::uuid(), 'title' => 'Later', 'token' => 'Second <i>one</i>'],
    ]]);

    $this->actingAs(missionOwner());
    Livewire::test(TasksRelationManager::class, ['ownerRecord' => $this->mission, 'pageClass' => ViewMission::class])
        ->assertSee(__('api.origin.by', ['name' => 'Other <i>program</i>']))->assertDontSeeHtml('<i>program</i>')->assertDontSeeHtml('<b>Survey</b>');
    Livewire::test(ViewQuote::class, ['record' => $quote->id])->assertSee('Later - '.__('api.origin.by', ['name' => 'Second <i>one</i>']))->assertDontSeeHtml('<i>one</i>');
});
