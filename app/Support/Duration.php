<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Durations stored as whole minutes: display in hours, conversion to
 * days for time sheets and time and materials (never a float).
 */
final class Duration
{
    public static function hours(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return match (true) {
            $h === 0 => "{$m} min",
            $m === 0 => "{$h} h",
            default => sprintf('%d h %02d', $h, $m),
        };
    }

    public static function days(int $minutes, int $hoursPerDay): BigDecimal
    {
        return BigDecimal::of($minutes)->dividedBy($hoursPerDay * 60, 2, RoundingMode::HalfUp);
    }
}
