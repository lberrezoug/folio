<?php

use App\Support\Money;
use Brick\Math\BigDecimal;

it('formats an amount in dinars the French way', function (mixed $amount, string $expected) {
    expect(Money::format($amount))->toBe($expected);
})->with([
    'millions' => [BigDecimal::of('1500000'), "1\u{202F}500\u{202F}000,00 DA"],
    'cents' => ['999.5', '999,50 DA'],
    'integer' => [12000, "12\u{202F}000,00 DA"],
    'negative' => ['-2500.75', "-2\u{202F}500,75 DA"],
    'zero' => ['0', '0,00 DA'],
]);

it('formats without decimals on request', function () {
    expect(Money::format('5000000', 0))->toBe("5\u{202F}000\u{202F}000 DA");
});

it('shows a dash for a missing amount', function () {
    expect(Money::format(null))->toBe('—');
});
