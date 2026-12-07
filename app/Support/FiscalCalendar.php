<?php

namespace App\Support;

use App\Settings\FiscalSettings;
use Carbon\CarbonImmutable;

/**
 * Upcoming tax deadlines to remind about: those whose next occurrence
 * falls within their notice period.
 */
final class FiscalCalendar
{
    public function __construct(private readonly FiscalSettings $settings) {}

    /**
     * @return list<array{label: string, date: CarbonImmutable, days_left: int}>
     */
    public function upcoming(CarbonImmutable $today): array
    {
        $result = [];

        foreach ($this->settings->deadlines as $deadline) {
            $date = $this->nextOccurrence($deadline['day'], $deadline['month'], $today);
            $left = (int) $today->startOfDay()->diffInDays($date->startOfDay());

            if ($left <= $deadline['notice_days']) {
                $result[] = ['label' => $deadline['label'], 'date' => $date, 'days_left' => $left];
            }
        }

        usort($result, fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        return $result;
    }

    private function nextOccurrence(int $day, int $month, CarbonImmutable $today): CarbonImmutable
    {
        foreach ([$today->year, $today->year + 1] as $year) {
            $first = CarbonImmutable::create($year, $month, 1);
            $date = $first->setDay(min($day, $first->daysInMonth));

            if ($date->greaterThanOrEqualTo($today->startOfDay())) {
                return $date;
            }
        }

        return $date;
    }
}
