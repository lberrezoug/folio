<?php

namespace App\Enums;

/**
 * Accent (primary) colour of the panel. Hand-written scales, 50 to 950: Color::hex()
 * regenerates lighter tints that lose contrast on dark glass.
 */
enum AccentColor: string
{
    case Blue = 'blue';
    case Red = 'red';
    case Violet = 'violet';
    case Emerald = 'emerald';

    public const DEFAULT = self::Blue;

    public function getLabel(): string
    {
        return __('appearance.accents.'.$this->value);
    }

    /**
     * @return array<int, string>
     */
    public function scale(): array
    {
        return match ($this) {
            // The blue of the website (#2858B8 at 600).
            self::Blue => [50 => 'rgb(238, 243, 252)', 100 => 'rgb(220, 230, 248)', 200 => 'rgb(188, 207, 241)', 300 => 'rgb(143, 176, 230)', 400 => 'rgb(111, 155, 255)', 500 => 'rgb(61, 111, 204)', 600 => 'rgb(40, 88, 184)', 700 => 'rgb(31, 74, 158)', 800 => 'rgb(29, 63, 130)', 900 => 'rgb(28, 55, 105)', 950 => 'rgb(19, 36, 67)'],
            self::Red => [50 => 'rgb(254, 242, 241)', 100 => 'rgb(253, 226, 223)', 200 => 'rgb(252, 199, 193)', 300 => 'rgb(249, 160, 150)', 400 => 'rgb(244, 109, 96)', 500 => 'rgb(234, 72, 58)', 600 => 'rgb(214, 48, 38)', 700 => 'rgb(180, 37, 29)', 800 => 'rgb(149, 34, 27)', 900 => 'rgb(124, 34, 28)', 950 => 'rgb(67, 13, 10)'],
            self::Violet => [50 => 'rgb(245, 243, 255)', 100 => 'rgb(237, 233, 254)', 200 => 'rgb(221, 214, 254)', 300 => 'rgb(196, 181, 253)', 400 => 'rgb(167, 139, 250)', 500 => 'rgb(139, 92, 246)', 600 => 'rgb(124, 58, 237)', 700 => 'rgb(109, 40, 217)', 800 => 'rgb(91, 33, 182)', 900 => 'rgb(76, 29, 149)', 950 => 'rgb(46, 16, 101)'],
            self::Emerald => [50 => 'rgb(236, 253, 245)', 100 => 'rgb(209, 250, 229)', 200 => 'rgb(167, 243, 208)', 300 => 'rgb(110, 231, 183)', 400 => 'rgb(52, 211, 153)', 500 => 'rgb(16, 185, 129)', 600 => 'rgb(5, 150, 105)', 700 => 'rgb(4, 120, 87)', 800 => 'rgb(6, 95, 70)', 900 => 'rgb(6, 78, 59)', 950 => 'rgb(2, 44, 34)'],
        };
    }
}
