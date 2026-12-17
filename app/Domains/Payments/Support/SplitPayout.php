<?php

namespace App\Domains\Payments\Support;

// Integer money maths for payouts. Everything is in cents and rounds half up, so the parts always add back up.
final class SplitPayout
{
    // Platform commission: gross x basis points / 10000
    public static function commission(int $grossCents, int $commissionBps): int
    {
        return intdiv($grossCents * $commissionBps + 5000, 10000);
    }

    // The part of a seller's amount that should have been reversed, given the order's refunds so far
    public static function share(int $amountCents, int $refundedCents, int $totalCents): int
    {
        if ($totalCents <= 0 || $refundedCents <= 0) {
            return 0;
        }

        $refundedCents = min($refundedCents, $totalCents);

        return intdiv(2 * $amountCents * $refundedCents + $totalCents, 2 * $totalCents);
    }
}
