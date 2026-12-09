<?php

namespace App\Domains\Inventory\Models;

use App\Domains\Inventory\Enums\StockReason;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Append-only. A movement records what happened, so it is never edited or deleted.
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'product_variant_id',
        'variant_name',
        'quantity_change',
        'quantity_after',
        'reason',
        'reference',
        'note',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'quantity_change' => 'integer',
            'quantity_after' => 'integer',
            'reason' => StockReason::class,
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Returning false cancels the operation
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
