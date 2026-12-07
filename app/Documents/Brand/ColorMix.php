<?php

namespace App\Documents\Brand;

use InvalidArgumentException;

/**
 * Brand kit color calculations. Also serves as a guard: a color goes into CSS,
 * so it must be strictly in #rrggbb format.
 */
final class ColorMix
{
    public static function isHex(string $value): bool
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1;
    }

    /**
     * Mixes the color with white: 0 leaves it intact, 1 gives white.
     */
    public static function tint(string $hex, float $ratio): string
    {
        if (! self::isHex($hex)) {
            throw new InvalidArgumentException('La couleur doit être au format #rrggbb.');
        }

        $ratio = max(0.0, min(1.0, $ratio));
        $channels = array_map(
            fn (string $pair): int => (int) round(hexdec($pair) + (255 - hexdec($pair)) * $ratio),
            str_split(substr($hex, 1), 2),
        );

        return sprintf('#%02x%02x%02x', ...$channels);
    }
}
