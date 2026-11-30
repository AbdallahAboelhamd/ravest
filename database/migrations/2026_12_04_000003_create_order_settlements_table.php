<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('order_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $table->string('status');
            $table->timestamp('settled_at')->nullable();
            // Cash model v0.2 (docs/module-contracts.md §0.2): this is a cash-flow
            // record, not a wallet-distribution ledger. Order money is physical
            // cash; the platform's only income from an order is the online
            // platform fee. Milestone columns fill in as confirmations arrive.
            $table->decimal('platform_fee_collected', 10, 2)->nullable();
            $table->decimal('cash_amount_due', 10, 2)->nullable();
            $table->decimal('cash_collected', 10, 2)->nullable();
            $table->decimal('cash_handed_to_laundry', 10, 2)->nullable();
            $table->decimal('laundry_price', 10, 2)->nullable();
            $table->decimal('pickup_trip_fee_paid', 10, 2)->nullable();
            $table->decimal('delivery_trip_fee_paid', 10, 2)->nullable();
            $table->decimal('points_discount_borne_by_platform', 10, 2)->default(0);
            // = platform_fee_collected. May go negative when the platform bears a
            // points discount — report, never clamp.
            $table->decimal('platform_net', 10, 2)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_settlements');
    }
};
