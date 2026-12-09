<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Gives every variant with stock one opening movement, so the ledger starts consistent.
    // Plain queries only, so later app code can never change what this migration does.
    public function up(): void
    {
        $rows = DB::table('product_variants')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('product_variants.quantity', '!=', 0)
            ->orderBy('product_variants.id')
            ->select('product_variants.id', 'product_variants.quantity', 'products.title')
            ->get();

        foreach ($rows->chunk(500) as $batch) {
            DB::table('stock_movements')->insert($batch->map(fn ($row) => [
                'product_variant_id' => $row->id,
                'variant_name' => $row->title,
                'quantity_change' => $row->quantity,
                'quantity_after' => $row->quantity,
                'reason' => 'opening',
                'reference' => null,
                'note' => 'Balance carried over when the ledger was introduced',
                'user_id' => null,
                'created_at' => now(),
            ])->all());
        }
    }

    public function down(): void
    {
        DB::table('stock_movements')
            ->where('note', 'Balance carried over when the ledger was introduced')
            ->delete();
    }
};
