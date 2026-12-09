<?php

namespace App\Domains\Payments\Actions;

use App\Domains\Payments\Models\StripeEvent;

class SettleStripeEvent
{
    // Records the outcome: processed, ignored, or failed with the reason
    public function handle(string $eventId, string $status, ?string $error = null): void
    {
        StripeEvent::whereKey($eventId)->update([
            'status' => $status,
            'error' => $error === null ? null : mb_substr($error, 0, 1000),
        ]);
    }
}
