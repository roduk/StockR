<?php

namespace App\Support;

/**
 * Spreadsheets run a CSV cell that starts with =, +, -, @, a tab or a
 * return as a formula. Exports put an apostrophe in front of such text, and
 * imports take it off again, so a downloaded file is safe to open and still
 * imports as it was.
 */
class Csv
{
    private const FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r"];

    public static function escape(mixed $value): mixed
    {
        // Numbers, including "-4" taken out of stock, stay numbers.
        if (! is_string($value) || is_numeric($value)) {
            return $value;
        }

        return self::startsFormula($value) ? "'".$value : $value;
    }

    public static function unescape(string $value): string
    {
        return str_starts_with($value, "'") && self::startsFormula(substr($value, 1)) ? substr($value, 1) : $value;
    }

    private static function startsFormula(string $value): bool
    {
        return $value !== '' && in_array($value[0], self::FORMULA_STARTS, true);
    }
}
