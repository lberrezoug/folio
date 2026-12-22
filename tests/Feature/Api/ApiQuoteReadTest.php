<?php

use App\Enums\ApiAbility;
use App\Models\Company;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    config(['folio.api.rate_per_minute' => 1000]);
    apiEnable();
    $this->travelTo('2026-10-01 09:00:00');
    [, $plain] = apiToken(days: 365);
    $this->withToken($plain);
    $this->company = Company::factory()->create(['api_sharing' => 'always']);
});

afterEach(fn () => File::delete(config('folio.api.seal_path')));

it('lists every quote of shared companies, created by hand or not', function () {
    $quote = SalesDocument::factory()->for($this->company)->has(SalesDocumentLine::factory()->state(['quantity' => '1.5', 'unit_price' => '1000.01']), 'lines')
        ->issued()->create(['subject' => 'By hand', 'payment_terms' => 'SECRET-terms']);
    SalesDocumentLine::factory()->for($quote, 'document')->create(['unit_price' => null]);
    SalesDocument::factory()->proforma()->for($this->company)->create();
    SalesDocument::factory()->create();

    $list = $this->getJson('/api/v1/quotes')->assertOk()->assertJsonCount(1, 'data');
    $one = $this->getJson("/api/v1/quotes/{$quote->public_id}")->assertOk();

    expect($list->json('data.0'))->toMatchArray([
        'subject' => 'By hand', 'status' => 'sent', 'number' => $quote->number, 'currency' => 'DZD', 'total' => '1500.02',
        'issued_on' => '2026-10-01', 'valid_until' => '2026-10-31', 'accepted_at' => null, 'external_reference' => null, 'mission' => null,
    ])
        ->and($one->json('data.lines.0'))->toMatchArray(['quantity' => '1.50', 'unit' => 'day', 'unit_price' => '1000.01', 'total' => '1500.02'])
        ->and($one->json('data.lines.1.unit_price'))->toBeNull()
        ->and(array_diff_key($one->json('data'), ['lines' => 0]))->toBe($list->json('data.0'))
        ->and($list->getContent().$one->getContent())->not->toContain('SECRET');
});

it('hides the quotes, missions and tasks of companies that are not shared', function () {
    $quote = SalesDocument::factory()->create();
    $proforma = SalesDocument::factory()->proforma()->for($this->company)->create();
    $mission = Mission::factory()->for($deleted = Company::factory()->create(['api_sharing' => 'always']))->create();
    $deleted->delete();

    foreach (["quotes/{$quote->public_id}", "quotes/{$proforma->public_id}", "missions/{$mission->public_id}", "missions/{$mission->public_id}/tasks"] as $path) {
        $this->getJson('/api/v1/'.$path)->assertNotFound();
    }
});

it('shows the mission of a quote, waiting or created', function () {
    $quote = SalesDocument::factory()->for($this->company)->create();
    $url = "/api/v1/quotes/{$quote->public_id}";
    $prepared = PreparedMission::factory()->for($quote, 'quote')->create();
    $this->getJson($url)->assertJsonPath('data.mission', ['id' => $prepared->public_id, 'state' => 'prepared']);

    $prepared->delete();
    $mission = Mission::factory()->for($this->company)->for($quote, 'quote')->create();
    $this->getJson($url)->assertJsonPath('data.mission', ['id' => $mission->public_id, 'state' => 'created']);
});

it('returns a mission and a quote again when their tasks or their mission change', function () {
    $quote = SalesDocument::factory()->for($this->company)->create();
    $mission = Mission::factory()->for($this->company)->create();
    $task = MissionTask::factory()->for($mission)->create();
    $this->travelTo('2026-11-01 09:00:00');
    $since = '?updated_since=2026-10-15';
    $this->getJson('/api/v1/missions'.$since)->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/quotes'.$since)->assertJsonCount(0, 'data');

    $task->update(['title' => 'Changed']);
    PreparedMission::factory()->for($quote, 'quote')->create();

    $this->getJson('/api/v1/missions'.$since)->assertJsonPath('data.0.id', $mission->public_id);
    $this->getJson("/api/v1/missions/{$mission->public_id}/tasks{$since}")->assertJsonPath('data.0.title', 'Changed');
    $this->getJson('/api/v1/quotes'.$since)->assertJsonPath('data.0.id', $quote->public_id);
});

it('tells the tokens that read quotes, and no other, that one was deleted', function () {
    $quote = SalesDocument::factory()->for($this->company)->create();
    $quote->delete();

    $this->getJson('/api/v1/deletions')->assertJsonPath('data.0.type', 'quote')->assertJsonPath('data.0.id', $quote->public_id);

    [, $plain] = apiToken([ApiAbility::Engagements]);
    $this->withToken($plain)->getJson('/api/v1/deletions')->assertJsonCount(0, 'data');
});

it('reads a page of quotes with a steady number of queries', function () {
    $count = function (): int {
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $this->getJson('/api/v1/quotes')->assertOk();

        return $queries;
    };
    SalesDocument::factory()->for($this->company)->create();
    $count();
    $one = $count();
    SalesDocument::factory()->count(10)->for($this->company)->create();

    expect($count())->toBe($one);
});

it('documents every route in the OpenAPI file', function () {
    $documented = [];
    $path = '';

    foreach (file(base_path('docs/openapi.yaml')) ?: [] as $line) {
        if (preg_match('/^  (\/\S*):$/', $line, $found) === 1) {
            $path = preg_replace('/\{\w+\}/', '{}', $found[1]);
        } elseif (preg_match('/^    (get|post|put|patch|delete):$/', $line, $found) === 1) {
            $documented[] = strtoupper($found[1]).' '.$path;
        }
    }

    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_starts_with($route->uri(), 'api/v1/'))
        ->map(fn ($route): string => $route->methods()[0].' '.preg_replace('/\{\w+\}/', '{}', substr($route->uri(), 6)))->values()->all();

    expect($documented)->toEqualCanonicalizing($routes);
});
