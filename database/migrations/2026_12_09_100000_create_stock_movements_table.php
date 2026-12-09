<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();

            // Nullable with nullOnDelete: deleting a variant must never erase its history
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();

            // A copy of the name at the time of the change, so history stays readable
            $table->string('variant_name');

            $table->integer('quantity_change');
            $table->integer('quantity_after');
            $table->string('reason', 32);
            $table->string('reference')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['product_variant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
