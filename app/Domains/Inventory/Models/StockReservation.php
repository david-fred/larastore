<?php

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

// Stock held for an order while its checkout is open. Held stock is not sold until the order is paid.
class StockReservation extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_FULFILLED = 'fulfilled';

    public const STATUS_RELEASED = 'released';

    protected $fillable = [
        'order_id',
        'product_variant_id',
        'quantity',
        'status',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'expires_at' => 'datetime',
        ];
    }
}
