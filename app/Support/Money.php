<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;

/**
 * Display of amounts in dinars without going through a float:
 * "1 500 000,00 DA" (narrow no-break space between thousands).
 */
final class Money
{
    private const THOUSANDS_SEPARATOR = "\u{202F}";

    public static function format(BigNumber|string|int|null $amount, int $scale = 2): string
    {
        if ($amount === null || $amount === '') {
            return '—';
        }

        return self::number($amount, $scale).' DA';
    }

    /**
     * Amount without the unit, for the columns of a line table (the total names it).
     */
    public static function number(BigNumber|string|int $amount, int $scale = 2): string
    {
        $value = (string) BigDecimal::of($amount)->toScale($scale, RoundingMode::HalfUp);

        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');
        [$integer, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        $grouped = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', self::THOUSANDS_SEPARATOR, $integer);

        return ($negative ? '-' : '').$grouped.($fraction !== '' ? ','.$fraction : '');
    }
}
