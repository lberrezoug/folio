<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;

/**
 * Amount written out in full for quotes and invoices, in traditional
 * spelling: "vingt et un", "quatre-vingts", "deux cent mille",
 * "un million de dinars algeriens".
 *
 * English is also available (in()). No dependency on the intl extension;
 * amounts up to 999 999 999 999,99.
 */
final class AmountInWords
{
    private const UNITS = [
        'zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf',
        'dix', 'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize',
    ];

    private const TENS = [2 => 'vingt', 3 => 'trente', 4 => 'quarante', 5 => 'cinquante', 6 => 'soixante'];

    /**
     * The amount in words in a document language: French spelling for "fr", English
     * ("one thousand two hundred Algerian dinars and fifty centimes") otherwise.
     */
    public static function in(string $locale, BigNumber|string|int $amount): string
    {
        return $locale === 'fr' ? self::dinars($amount) : self::english($amount);
    }

    public static function english(BigNumber|string|int $amount): string
    {
        $value = BigDecimal::of($amount)->toScale(2, RoundingMode::Unnecessary);
        $negative = $value->isNegative();
        [$integral, $fraction] = explode('.', (string) $value->abs());
        $dinars = (int) $integral;
        $centimes = (int) $fraction;

        $words = self::englishNumber($dinars).' Algerian '.($dinars === 1 ? 'dinar' : 'dinars');

        if ($centimes > 0) {
            $words .= ' and '.self::englishNumber($centimes).($centimes === 1 ? ' centime' : ' centimes');
        }

        return ($negative ? 'minus ' : '').$words;
    }

    private static function englishNumber(int $number): string
    {
        $units = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten',
            'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
        $tens = [2 => 'twenty', 3 => 'thirty', 4 => 'forty', 5 => 'fifty', 6 => 'sixty', 7 => 'seventy', 8 => 'eighty', 9 => 'ninety'];

        if ($number < 20) {
            return $units[$number];
        }

        if ($number < 100) {
            return $tens[intdiv($number, 10)].($number % 10 > 0 ? '-'.$units[$number % 10] : '');
        }

        if ($number < 1000) {
            $rest = $number % 100;

            return $units[intdiv($number, 100)].' hundred'.($rest > 0 ? ' and '.self::englishNumber($rest) : '');
        }

        foreach ([1_000_000_000 => 'billion', 1_000_000 => 'million', 1000 => 'thousand'] as $scale => $noun) {
            if ($number >= $scale) {
                $rest = $number % $scale;
                $glue = $rest === 0 ? '' : ($rest < 100 ? ' and ' : ' ');

                return self::englishNumber(intdiv($number, $scale)).' '.$noun.$glue.($rest > 0 ? self::englishNumber($rest) : '');
            }
        }

        return (string) $number;
    }

    public static function dinars(BigNumber|string|int $amount): string
    {
        $value = BigDecimal::of($amount)->toScale(2, RoundingMode::Unnecessary);
        $negative = $value->isNegative();
        $value = $value->abs();

        [$integral, $fraction] = explode('.', (string) $value);
        $dinars = (int) $integral;
        $centimes = (int) $fraction;

        $words = self::number($dinars);

        // "un million de dinars", but "un million cinq cent mille dinars".
        $words .= $dinars >= 1_000_000 && $dinars % 1_000_000 === 0 ? ' de ' : ' ';
        $words .= $dinars > 1 ? 'dinars algériens' : 'dinar algérien';

        if ($centimes > 0) {
            $words .= ' et '.self::number($centimes).($centimes > 1 ? ' centimes' : ' centime');
        }

        return ($negative ? 'moins ' : '').$words;
    }

    private static function number(int $number): string
    {
        if ($number === 0) {
            return self::UNITS[0];
        }

        $parts = [];

        foreach ([1_000_000_000 => 'milliard', 1_000_000 => 'million'] as $scale => $noun) {
            $count = intdiv($number, $scale);
            $number %= $scale;

            if ($count > 0) {
                // Million and milliard are nouns: "deux cents millions".
                $parts[] = self::belowThousand($count, true).' '.$noun.($count > 1 ? 's' : '');
            }
        }

        $thousands = intdiv($number, 1000);
        $number %= 1000;

        if ($thousands > 0) {
            // Mille is invariable and freezes the "cent" and "vingt" that precede it.
            $parts[] = $thousands === 1 ? 'mille' : self::belowThousand($thousands, false).' mille';
        }

        if ($number > 0) {
            $parts[] = self::belowThousand($number, true);
        }

        return implode(' ', $parts);
    }

    /**
     * @param  bool  $final  true if nothing follows, or a noun (million, milliard): "cents" and "vingts" take the plural.
     */
    private static function belowThousand(int $number, bool $final): string
    {
        $hundreds = intdiv($number, 100);
        $rest = $number % 100;

        if ($hundreds === 0) {
            return self::belowHundred($rest, $final);
        }

        $words = $hundreds === 1 ? 'cent' : self::UNITS[$hundreds].' cent';

        if ($rest === 0) {
            return $words.($hundreds > 1 && $final ? 's' : '');
        }

        return $words.' '.self::belowHundred($rest, $final);
    }

    private static function belowHundred(int $number, bool $final): string
    {
        if ($number <= 16) {
            return self::UNITS[$number];
        }

        if ($number < 20) {
            return 'dix-'.self::UNITS[$number - 10];
        }

        $tens = intdiv($number, 10);
        $unit = $number % 10;

        if ($tens === 7 || $tens === 9) {
            // 70 to 79 and 90 to 99: soixante or quatre-vingt followed by 10 to 19.
            $base = $tens === 7 ? 'soixante' : 'quatre-vingt';
            $link = $tens === 7 && $unit === 1 ? ' et ' : '-';

            return $base.$link.self::belowHundred(10 + $unit, $final);
        }

        if ($tens === 8) {
            return $unit === 0 ? 'quatre-vingt'.($final ? 's' : '') : 'quatre-vingt-'.self::UNITS[$unit];
        }

        if ($unit === 0) {
            return self::TENS[$tens];
        }

        return self::TENS[$tens].($unit === 1 ? ' et un' : '-'.self::UNITS[$unit]);
    }
}
