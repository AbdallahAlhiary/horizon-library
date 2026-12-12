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
}
