<?php

namespace App\Domains\Payments\Models;

use Illuminate\Database\Eloquent\Model;

// One row per Stripe event we have received. The ID is Stripe's, so it is the primary key.
class StripeEvent extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'stripe_events';

    protected $fillable = ['id', 'type', 'status', 'error'];
}
