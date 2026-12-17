<?php

namespace App\Support;

class Money
{
    /**
     * Convert a user-typed amount ("10", "10.5", "10,50", "$1.234,56") into cents.
     * Returns null when the value is not a valid positive amount with at most two decimals.
     */
    public static function toCents(mixed $value): ?int
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $clean = preg_replace('/[\s$]/u', '', $value) ?? '';

        if ($clean === '' || ! preg_match('/^\d[\d.,]*$/', $clean)) {
            return null;
        }

        $lastDot = strrpos($clean, '.');
        $lastComma = strrpos($clean, ',');

        if ($lastDot !== false && $lastComma !== false) {
            // Both present: the last one is the decimal separator.
            $decimal = $lastDot > $lastComma ? '.' : ',';
            $thousands = $decimal === '.' ? ',' : '.';
            $clean = str_replace($thousands, '', $clean);
        } else {
            $decimal = $lastComma !== false ? ',' : '.';
        }

        if (substr_count($clean, $decimal) > 1) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode($decimal, $clean), 2, '');

        if ($whole === '' || strlen($fraction) > 2 || strlen($whole) > 9) {
            return null;
        }

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
