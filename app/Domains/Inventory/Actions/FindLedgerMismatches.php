<?php

namespace App\Domains\Inventory\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FindLedgerMismatches
{
    public function handle(): Collection
    {
        return DB::table('product_variants as v')
            ->leftJoin('stock_movements as m', 'm.product_variant_id', '=', 'v.id')
            ->groupBy('v.id', 'v.quantity')
            ->select('v.id', 'v.quantity', DB::raw('COALESCE(SUM(m.quantity_change), 0) AS ledger_total'))
            ->get()
            ->filter(fn ($row) => (int) $row->ledger_total !== (int) $row->quantity)
            ->values();
    }
}
