<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connected_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('stripe_account_id')->unique();
            $table->boolean('payouts_enabled')->default(false);
            $table->boolean('details_submitted')->default(false);
            $table->timestamps();
        });

        Schema::create('vendor_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained();
            // Copies, so the seller and order records stay readable whatever happens to them later
            $table->string('order_reference');
            $table->string('vendor_name');
            $table->string('payment_intent_id')->nullable();
            $table->unsignedBigInteger('gross_cents');
            $table->unsignedInteger('commission_bps');
            $table->unsignedBigInteger('commission_cents');
            // The seller's share after commission, before any refunds
            $table->unsignedBigInteger('amount_cents');
            // How much of the share has been taken back by refunds
            $table->unsignedBigInteger('reversed_cents')->default(0);
            $table->string('status', 16)->default('pending'); // pending, transferred, failed, cancelled
            // Set when the order ships, so a seller who finishes onboarding later can still be paid
            $table->timestamp('ready_at')->nullable();
            $table->string('stripe_transfer_id')->nullable()->unique();
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'vendor_id']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_payouts');
        Schema::dropIfExists('connected_accounts');
    }
};
