<?php

namespace App\Domains\Payments\Actions;

use App\Domains\Payments\Enums\ClaimResult;
use Illuminate\Support\Facades\DB;

class ClaimStripeEvent
{
    public function handle(string $eventId, string $type): ClaimResult
    {
        // The primary key makes this insert succeed for exactly one delivery of the event
        $inserted = DB::table('stripe_events')->insertOrIgnore([
            'id' => $eventId,
            'type' => $type,
            'status' => 'received',
            'error' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted === 1) {
            return ClaimResult::Process;
        }

        // Failed events are retried. So are events left in "received" by a crash, after five minutes.
        $reclaimed = DB::table('stripe_events')
            ->where('id', $eventId)
            ->where(function ($query) {
                $query->where('status', 'failed')
                    ->orWhere(function ($query) {
                        $query->where('status', 'received')
                            ->where('updated_at', '<', now()->subMinutes(5));
                    });
            })
            ->update(['status' => 'received', 'error' => null, 'updated_at' => now()]);

        if ($reclaimed === 1) {
            return ClaimResult::Process;
        }

        $status = DB::table('stripe_events')->where('id', $eventId)->value('status');

        return in_array($status, ['processed', 'ignored'], true)
            ? ClaimResult::Skip
            : ClaimResult::Busy;
    }
}
