<?php

namespace App\Domains\Inventory\Enums;

enum StockReason: string
{
    case Opening = 'opening';
    case Sale = 'sale';
    case Refund = 'refund';
    case ManualAdjustment = 'manual_adjustment';
    case BulkEdit = 'bulk_edit';

    public function label(): string
    {
        return match ($this) {
            self::Opening => 'Opening balance',
            self::Sale => 'Sale',
            self::Refund => 'Refund restock',
            self::ManualAdjustment => 'Manual adjustment',
            self::BulkEdit => 'Bulk edit',
        };
    }
}
