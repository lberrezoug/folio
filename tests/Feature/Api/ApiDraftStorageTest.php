<?php

use App\Models\ApiReference;
use App\Models\ApiRemoval;
use App\Models\Company;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use App\Support\Compliance\FullDataExport;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

it('gives quotes and tasks a public identifier, and keeps one assigned beforehand', function () {
    $assigned = (string) Str::uuid();
    $task = MissionTask::factory()->make();
    $task->forceFill(['public_id' => $assigned])->save();

    expect(Str::isUuid(SalesDocument::factory()->create()->public_id))->toBeTrue()
        ->and(Str::isUuid(MissionTask::factory()->create()->public_id))->toBeTrue()
        ->and($task->fresh()->public_id)->toBe($assigned);
});

it('does not let a form choose the public identifier or the token name', function () {
    foreach ([new SalesDocument, new Mission, new MissionTask] as $model) {
        expect($model->isFillable('public_id'))->toBeFalse()
            ->and($model->isFillable('api_token_name'))->toBeFalse();
    }
});

it('accepts a reference once per type of record', function () {
    $create = fn (string $type, string $reference) => ApiReference::query()->forceCreate([
        'type' => $type, 'reference' => $reference, 'public_id' => (string) Str::uuid(), 'token_name' => 'Test client',
    ]);

    $create('quote', 'REF-1');
    $create('mission', 'REF-1');
    // Capitals matter, on every database.
    $create('quote', 'ref-1');

    expect(ApiReference::query()->count())->toBe(3)
        ->and(ApiReference::query()->where('type', 'quote')->where('reference', 'ref-1')->count())->toBe(1)
        ->and(fn () => $create('quote', 'REF-1'))->toThrow(UniqueConstraintViolationException::class);
});

it('drops a prepared mission with its draft quote, and remembers the reference', function () {
    $prepared = PreparedMission::factory()->create();
    ApiReference::query()->forceCreate([
        'type' => 'mission', 'reference' => 'M-1', 'public_id' => $prepared->public_id, 'token_name' => 'Test client',
    ]);

    expect($prepared->quote->preparedMission?->is($prepared))->toBeTrue()
        ->and($prepared->fresh()->tasks)->toBe($prepared->tasks);

    $prepared->quote->delete();

    expect(PreparedMission::query()->count())->toBe(0)
        ->and(ApiReference::query()->where('reference', 'M-1')->exists())->toBeTrue();
});

it('notes a deleted quote of a shared company, never a proforma', function () {
    $company = Company::factory()->create(['api_sharing' => 'always']);
    $quote = SalesDocument::factory()->for($company)->create();

    $quote->delete();
    SalesDocument::factory()->proforma()->for($company)->create()->delete();

    $removal = ApiRemoval::query()->sole();
    expect($removal->type)->toBe('quote')
        ->and($removal->public_id)->toBe($quote->public_id)
        ->and($removal->reason)->toBe(ApiRemoval::DELETED);
});

it('follows a draft quote moved to another company', function () {
    $shared = Company::factory()->create(['api_sharing' => 'always']);
    $private = Company::factory()->create(['api_sharing' => 'never']);
    $quote = SalesDocument::factory()->for($shared)->create()->fresh();

    $quote->update(['company_id' => $private->id]);
    expect(ApiRemoval::query()->sole()->reason)->toBe(ApiRemoval::WITHDRAWN);

    $quote->update(['company_id' => $shared->id]);
    expect(ApiRemoval::query()->count())->toBe(0);

    $quote->update(['company_id' => $private->id]);
    $private->update(['api_sharing' => 'always']);
    expect(ApiRemoval::query()->count())->toBe(0);
});

it('exports prepared missions, not the references', function () {
    $prepared = PreparedMission::factory()->create();

    expect(app(FullDataExport::class)->rows('missions_preparees')[0]['title'])->toBe($prepared->title)
        ->and(FullDataExport::EXCLUDED_MODELS)->toContain(ApiReference::class);
});
