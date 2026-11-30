<?php

namespace App\Support;

final class Money
{
    // Dollars from a form or Stripe become integer cents. This is the only float-to-int step.
    public static function toCents(float|int|string|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        return (int) round((float) $amount * 100);
    }

    // Integer cents become an exact two-decimal string, with no float involved
    public static function toDecimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return $sign . intdiv($abs, 100) . '.' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function format(int $cents): string
    {
        return '$' . self::toDecimal($cents);
    }
}
