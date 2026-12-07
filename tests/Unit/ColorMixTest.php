<?php

use App\Documents\Brand\ColorMix;

it('lightens a color toward white', function () {
    expect(ColorMix::tint('#000000', 0.5))->toBe('#808080')
        ->and(ColorMix::tint('#B4622D', 0))->toBe('#b4622d')
        ->and(ColorMix::tint('#B4622D', 1))->toBe('#ffffff');
});

it('recognizes a hexadecimal color', function (string $value, bool $expected) {
    expect(ColorMix::isHex($value))->toBe($expected);
})->with([
    ['#14213D', true],
    ['#abc', false],
    ['red', false],
    ['#14213D; } body { display: none', false],
]);

it('refuses to lighten an invalid color', function () {
    ColorMix::tint('red', 0.5);
})->throws(InvalidArgumentException::class);
