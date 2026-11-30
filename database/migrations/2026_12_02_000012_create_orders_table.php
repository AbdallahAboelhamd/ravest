<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_number')->nullable()->unique();
            $table->foreignId('customer_id')->constrained('users');
            $table->foreignId('laundry_id')->constrained();
            $table->string('status', 40)->default('pending_payment');
            $table->foreignId('pickup_address_id')->nullable()->constrained('addresses');
            $table->foreignId('delivery_address_id')->nullable()->constrained('addresses');
            $table->foreignId('pickup_zone_id')->nullable()->constrained('service_zones');
            $table->foreignId('delivery_zone_id')->nullable()->constrained('service_zones');
            $table->json('pickup_address_snapshot');
            $table->json('delivery_address_snapshot');
            $table->string('contact_phone')->nullable();
            $table->timestamp('pickup_scheduled_at')->nullable();
            $table->timestamp('delivery_scheduled_at')->nullable();
            $table->timestamp('estimated_ready_at')->nullable();
            $table->boolean('is_urgent')->default(false);
            $table->decimal('platform_fee', 10, 2);
            $table->decimal('cash_amount_due', 10, 2);
            $table->timestamp('platform_fee_paid_at')->nullable();
            $table->decimal('estimated_total', 10, 2);
            $table->decimal('final_total', 10, 2)->nullable();
            $table->decimal('items_subtotal', 10, 2)->default(0);
            $table->decimal('extras_total', 10, 2)->default(0);
            $table->decimal('pickup_fee', 10, 2)->default(0);
            $table->decimal('delivery_fee', 10, 2)->default(0);
            $table->decimal('extra_fee', 10, 2)->default(0);
            $table->decimal('vat_amount', 10, 2)->nullable();
            $table->foreignId('offer_id')->nullable()->constrained();
            $table->decimal('offer_discount', 10, 2)->default(0);
            $table->decimal('points_discount', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->string('payment_status', 24)->default('pending');
            $table->timestamp('payment_expires_at')->nullable();
            $table->timestamp('placed_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by_role', 24)->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamp('customer_confirmed_at')->nullable();
            $table->string('idempotency_key');
            $table->text('pickup_code')->nullable();
            $table->text('delivery_code')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['customer_id', 'idempotency_key']);
            $table->index(['customer_id', 'status']);
            $table->index(['laundry_id', 'status']);
            $table->index(['status', 'created_at']);
            $table->index(['pickup_zone_id', 'status']);
            $table->index('payment_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
