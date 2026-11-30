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
            $table->decimal('laundry_gross', 10, 2);
            $table->decimal('commission_rate_snapshot', 5, 2);
            $table->string('commission_type_snapshot');
            $table->decimal('platform_commission', 10, 2);
            $table->decimal('laundry_net', 10, 2);
            $table->decimal('driver_pickup_earned', 10, 2);
            $table->decimal('driver_delivery_earned', 10, 2);
            $table->decimal('points_discount_borne_by_platform', 10, 2)->default(0);
            // May be negative (points discount borne by the platform) — report, never clamp.
            $table->decimal('platform_net', 10, 2);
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
