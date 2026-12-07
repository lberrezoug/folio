<?php

namespace App\Support;

use App\Enums\TaskStatus;
use App\Models\Mission;
use App\Models\MissionTask;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Weekly update data: tasks done over the last 7 days,
 * next 5 tasks (by due date, no due date last), progress.
 */
final class WeeklyProgress
{
    public const PLANNED_LIMIT = 5;

    /**
     * @param  list<string>  $done
     * @param  list<string>  $planned
     */
    public function __construct(
        public readonly array $done,
        public readonly array $planned,
        public readonly int $percent,
        public readonly CarbonImmutable $weekStart,
    ) {}

    public static function for(Mission $mission, CarbonImmutable $today): self
    {
        $tasks = $mission->tasks()->get();

        $done = $tasks
            ->filter(fn (MissionTask $t): bool => $t->status === TaskStatus::Done
                && $t->done_on !== null
                && $t->done_on->betweenIncluded($today->subDays(6), $today))
            ->sortBy(fn (MissionTask $t): string => $t->done_on?->format('Y-m-d') ?? '')
            ->pluck('title')->values()->all();

        $planned = $tasks
            ->reject(fn (MissionTask $t): bool => $t->status === TaskStatus::Done)
            ->sortBy(fn (MissionTask $t): string => $t->due_on?->format('Y-m-d') ?? '9999-12-31')
            ->take(self::PLANNED_LIMIT)
            ->pluck('title')->values()->all();

        $total = $tasks->count();
        $finished = $tasks->filter(fn (MissionTask $t): bool => $t->status === TaskStatus::Done)->count();
        $percent = $total === 0 ? 0 : BigDecimal::of($finished * 100)->dividedBy($total, 0, RoundingMode::HalfUp)->toInt();

        return new self($done, $planned, $percent, $today->startOfWeek(CarbonInterface::MONDAY));
    }
}
