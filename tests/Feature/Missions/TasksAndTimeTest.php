<?php

use App\Enums\TaskStatus;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

it('dates a task\'s completion when it becomes "done"', function () {
    $task = MissionTask::factory()->create();

    $task->update(['status' => TaskStatus::Done]);
    expect($task->done_on?->format('d/m/Y'))->toBe('15/06/2026');

    $task->update(['status' => TaskStatus::Doing]);
    expect($task->done_on)->toBeNull();
});

it('keeps an entered completion date', function () {
    $task = MissionTask::factory()->create();

    $task->update(['status' => TaskStatus::Done, 'done_on' => '2026-06-12']);

    expect($task->done_on?->format('d/m/Y'))->toBe('12/06/2026');
});

it('records a time entry linked to a task of the mission', function () {
    $mission = Mission::factory()->create();
    $task = MissionTask::factory()->for($mission)->create();

    $entry = TimeEntry::factory()->for($mission)->create(['mission_task_id' => $task->id, 'minutes' => 90]);

    expect((int) $mission->timeEntries()->sum('minutes'))->toBe(90)->and($entry->task?->id)->toBe($task->id);
});

it('refuses a zero duration or one longer than a day', function (int $minutes) {
    TimeEntry::factory()->create(['minutes' => $minutes]);
})->with([0, 1441])->throws(ValidationException::class);

it('refuses a task from another mission', function () {
    $entry = TimeEntry::factory()->create();
    $foreign = MissionTask::factory()->create();

    $entry->update(['mission_task_id' => $foreign->id]);
})->throws(ValidationException::class);
