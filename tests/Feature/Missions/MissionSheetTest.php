<?php

use App\Actions\Missions\IssueMissionSheet;
use App\Enums\MissionSheetKind;
use App\Exceptions\LockedDocumentException;
use App\Models\Mission;
use App\Models\MissionSheet;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

it('stores a valid sheet of each kind', function (MissionSheetKind $kind) {
    $sheet = MissionSheet::factory()->{$kind->value}()->create();

    expect($sheet->fresh()->kind)->toBe($kind)
        ->and($sheet->fresh()->data)->toBeArray()
        ->and($sheet->issued_on)->toBeNull();
})->with([MissionSheetKind::Kickoff, MissionSheetKind::Delivery, MissionSheetKind::Closing]);

it('stores the data of a sheet encrypted', function () {
    MissionSheet::factory()->kickoff()->create(['data' => ['access_provided' => 'door code 4821']]);

    expect(DB::table('mission_sheets')->value('data'))->not->toContain('4821')
        ->and(MissionSheet::query()->sole()->data['access_provided'])->toBe('door code 4821');
});

it('refuses unknown keys in the data', function () {
    MissionSheet::factory()->kickoff()->create(['data' => ['main_contact' => 'A', 'html' => '<b>x</b>']]);
})->throws(ValidationException::class);

it('reports every error at once', function () {
    try {
        MissionSheet::factory()->delivery()->create(['data' => [
            'delivered_on' => 'not a date',
            'deliverables' => [],
            'acceptance_days' => 99,
        ]]);
        $this->fail('Expected a validation error.');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toContain('delivered_on', 'deliverables', 'acceptance_days');
    }
});

it('accepts a delivery sheet with a list of deliverables', function () {
    $sheet = MissionSheet::factory()->delivery()->create(['data' => [
        'delivered_on' => '2026-06-14',
        'deliverables' => [['label' => 'Audit report'], ['label' => 'Action plan', 'quantity' => '2']],
        'acceptance_days' => 5,
    ]]);

    expect($sheet->fresh()->data['deliverables'])->toHaveCount(2);
});

it('refuses a deliverable without label and too long free text', function () {
    MissionSheet::factory()->delivery()->create(['data' => [
        'deliverables' => [['label' => '']],
    ]]);
})->throws(ValidationException::class);

it('refuses control characters in text fields', function () {
    MissionSheet::factory()->kickoff()->create(['data' => ['main_contact' => "A\0B"]]);
})->throws(ValidationException::class);

it('allows only one kick-off sheet and one closing sheet per mission', function (MissionSheetKind $kind) {
    $mission = Mission::factory()->create();
    MissionSheet::factory()->for($mission)->{$kind->value}()->create();

    MissionSheet::factory()->for($mission)->{$kind->value}()->create();
})->with([MissionSheetKind::Kickoff, MissionSheetKind::Closing])->throws(ValidationException::class);

it('allows several delivery sheets on a mission', function () {
    $mission = Mission::factory()->create();
    MissionSheet::factory()->count(2)->for($mission)->delivery()->create();

    expect($mission->sheets()->count())->toBe(2);
});

it('issues a sheet, then freezes it', function () {
    $sheet = MissionSheet::factory()->kickoff()->create();

    app(IssueMissionSheet::class)->handle($sheet);

    expect($sheet->fresh()->issued_on->toDateString())->toBe('2026-06-15');

    $sheet->data = ['main_contact' => 'Someone else'];
    $sheet->save();
})->throws(LockedDocumentException::class);

it('refuses to issue twice', function () {
    $sheet = MissionSheet::factory()->closing()->create();
    app(IssueMissionSheet::class)->handle($sheet);

    app(IssueMissionSheet::class)->handle($sheet->fresh());
})->throws(LockedDocumentException::class);

it('refuses to delete an issued sheet but deletes a draft', function () {
    $draft = MissionSheet::factory()->kickoff()->create();
    $draft->delete();
    expect(MissionSheet::query()->count())->toBe(0);

    $issued = MissionSheet::factory()->closing()->issued()->create();
    $issued->delete();
})->throws(LockedDocumentException::class);

it('lets the signed scan be filed on an issued sheet', function () {
    $sheet = MissionSheet::factory()->delivery()->issued()->create();

    $sheet->forceFill(['signed_file_path' => 'mission-sheets/scan.pdf'])->save();

    expect($sheet->fresh()->signed_file_path)->toBe('mission-sheets/scan.pdf');
});

it('keeps the sheets of a mission that cannot be deleted', function () {
    $sheet = MissionSheet::factory()->kickoff()->create();

    expect(fn () => $sheet->mission->delete())->toThrow(QueryException::class);
});
