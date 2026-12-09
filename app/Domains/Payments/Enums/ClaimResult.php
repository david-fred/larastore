<?php

namespace App\Domains\Payments\Enums;

enum ClaimResult: string
{
    case Process = 'process'; // Handle this delivery
    case Skip = 'skip';       // Already processed, acknowledge without handling
    case Busy = 'busy';       // Another delivery is in progress, ask Stripe to retry later
}
