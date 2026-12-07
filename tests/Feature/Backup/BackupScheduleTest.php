<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

function backupScheduledEvent(string $command): ?Event
{
    return collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_ends_with((string) $event->command, $command));
}

it('schedules cleanup, backup and health check after the midnight tasks', function (string $command, string $expression) {
    $event = backupScheduledEvent($command);

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe($expression)
        ->and($event->withoutOverlapping)->toBeTrue();
})->with([
    'cleanup at 01:00' => [' backup:clean', '0 1 * * *'],
    'backup at 01:30' => [' backup:run', '30 1 * * *'],
    'health check at 02:30' => [' backup:monitor', '30 2 * * *'],
]);
