<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_price_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('staff_id')->nullable()->constrained('users');
            $table->decimal('old_total', 10, 2);
            $table->decimal('new_total', 10, 2);
            $table->text('reason');
            $table->string('status', 24)->default('pending_customer');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_price_adjustments');
    }
};
