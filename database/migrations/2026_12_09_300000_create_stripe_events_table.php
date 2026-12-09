<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stripe_events', function (Blueprint $table) {
            // Stripe's event ID, so a repeated delivery can never be stored twice
            $table->string('id')->primary();
            $table->string('type');
            $table->string('status', 16)->default('received'); // received, processed, ignored, failed
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_events');
    }
};
