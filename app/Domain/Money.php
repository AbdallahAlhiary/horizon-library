<?php

namespace App\Domain;

/** Amounts are integers in minor units (fils for JOD). */
final class Money
{
    public static function format(int $minor): string
    {
        $units = (int) config('library.currency_minor_units', 3);
        $sign = $minor < 0 ? '-' : '';

        return sprintf('%s%s %s', $sign, config('library.currency', 'JOD'), number_format(abs($minor) / (10 ** $units), $units));
    }

    /** "1.25" -> 1250 for three minor digits. Exact: no floating point. */
    public static function parse(string $amount): int
    {
        $units = (int) config('library.currency_minor_units', 3);
        if (! preg_match('/^(\d+)(?:\.(\d+))?$/', trim($amount), $m) || strlen($m[2] ?? '') > $units) {
            throw new RuleViolation('amount', 'Enter an amount like 1.250.');
        }

        return (int) $m[1] * (10 ** $units) + (int) str_pad($m[2] ?? '', $units, '0');
    }
}
