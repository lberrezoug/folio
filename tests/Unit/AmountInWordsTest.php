<?php

use App\Support\AmountInWords;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\RoundingNecessaryException;

it('writes the amount in words, in Algerian dinars', function (string $amount, string $words) {
    expect(AmountInWords::dinars($amount))->toBe($words);
})->with([
    // Amounts required by the specification.
    '0' => ['0', 'zéro dinar algérien'],
    '1' => ['1', 'un dinar algérien'],
    '80' => ['80', 'quatre-vingts dinars algériens'],
    '1 000 000' => ['1000000', 'un million de dinars algériens'],
    '4 999 999,99' => ['4999999.99', 'quatre millions neuf cent quatre-vingt-dix-neuf mille neuf cent quatre-vingt-dix-neuf dinars algériens et quatre-vingt-dix-neuf centimes'],
    // Agreement and linking rules.
    '17' => ['17', 'dix-sept dinars algériens'],
    '21' => ['21', 'vingt et un dinars algériens'],
    '71' => ['71', 'soixante et onze dinars algériens'],
    '72' => ['72', 'soixante-douze dinars algériens'],
    '81' => ['81', 'quatre-vingt-un dinars algériens'],
    '91' => ['91', 'quatre-vingt-onze dinars algériens'],
    '100' => ['100', 'cent dinars algériens'],
    '200' => ['200', 'deux cents dinars algériens'],
    '201' => ['201', 'deux cent un dinars algériens'],
    '1 000' => ['1000', 'mille dinars algériens'],
    '2 000' => ['2000', 'deux mille dinars algériens'],
    '80 000' => ['80000', 'quatre-vingt mille dinars algériens'],
    '200 000' => ['200000', 'deux cent mille dinars algériens'],
    '1 500 000' => ['1500000', 'un million cinq cent mille dinars algériens'],
    '2 000 000' => ['2000000', 'deux millions de dinars algériens'],
    '200 000 000' => ['200000000', 'deux cents millions de dinars algériens'],
    '1 000 000 000' => ['1000000000', 'un milliard de dinars algériens'],
    '1,50' => ['1.50', 'un dinar algérien et cinquante centimes'],
    '0,01' => ['0.01', 'zéro dinar algérien et un centime'],
    '-1 200' => ['-1200', 'moins mille deux cents dinars algériens'],
]);

it('accepts a BigDecimal or an integer', function () {
    expect(AmountInWords::dinars(BigDecimal::of('150000.00')))->toBe('cent cinquante mille dinars algériens')
        ->and(AmountInWords::dinars(30))->toBe('trente dinars algériens');
});

it('refuses an amount with more than two decimals rather than rounding it', function () {
    AmountInWords::dinars('10.555');
})->throws(RoundingNecessaryException::class);
