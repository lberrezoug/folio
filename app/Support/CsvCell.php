<?php

namespace App\Support;

/**
 * CSV cell intended for a spreadsheet: any text starting (after any
 * spaces) with = + - @ tab or carriage return is prefixed with an
 * apostrophe, to neutralize formula injection.
 */
final class CsvCell
{
    private const DANGEROUS = ['=', '+', '-', '@', "\t", "\r"];

    public static function safe(string $value): string
    {
        // A spreadsheet ignores leading spaces: look at the first useful character.
        $first = ltrim($value, " \t\r\n")[0] ?? '';

        return $first !== '' && in_array($first, self::DANGEROUS, true) ? "'".$value : $value;
    }
}
