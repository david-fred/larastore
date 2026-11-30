<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // table => [decimal column, cents column]
    private array $tables = [
        'products' => ['price', 'price_cents'],
        'product_variants' => ['price', 'price_cents'],
        'order_items' => ['price', 'price_cents'],
        'orders' => ['total', 'total_cents'],
        'refunds' => ['amount', 'amount_cents'],
    ];

    public function up(): void
    {
        foreach ($this->tables as $table => [$decimal, $cents]) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger($cents)->default(0));

            // The conversion is written here, not imported from app code, so the migration never changes when the app does
            DB::table($table)->chunkById(500, function ($rows) use ($table, $decimal, $cents) {
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)->update([
                        $cents => (int) round((float) $row->{$decimal} * 100),
                    ]);
                }
            });

            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($decimal));
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table => [$decimal, $cents]) {
            Schema::table($table, fn (Blueprint $t) => $t->decimal($decimal, 10, 2)->default(0));

            DB::table($table)->chunkById(500, function ($rows) use ($table, $decimal, $cents) {
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)->update([
                        $decimal => number_format($row->{$cents} / 100, 2, '.', ''),
                    ]);
                }
            });

            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($cents));
        }
    }
};
