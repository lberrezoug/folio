<?php

use App\Support\Duration;

it('displays a duration in hours and minutes', function (int $minutes, string $expected) {
    expect(Duration::hours($minutes))->toBe($expected);
})->with([
    [45, '45 min'],
    [60, '1 h'],
    [90, '1 h 30'],
    [485, '8 h 05'],
]);

it('converts minutes to days, to the hundredth', function (int $minutes, int $hoursPerDay, string $expected) {
    expect((string) Duration::days($minutes, $hoursPerDay))->toBe($expected);
})->with([
    [480, 8, '1.00'],
    [240, 8, '0.50'],
    [100, 8, '0.21'],
    [2700, 7, '6.43'],
]);
