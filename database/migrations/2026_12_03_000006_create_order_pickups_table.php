<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_pickups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained();
            $table->foreignId('driver_assignment_id')->nullable()->constrained();
            $table->timestamp('received_at')->nullable();
            $table->unsignedInteger('pieces_count')->nullable();
            $table->decimal('weight_kg', 8, 3)->nullable();
            $table->timestamp('handed_to_laundry_at')->nullable();
            $table->timestamp('laundry_received_at')->nullable();
            $table->foreignId('laundry_received_by')->nullable()->constrained('users');
            $table->decimal('cash_collected_amount', 10, 2)->nullable();
            $table->timestamp('cash_collected_at')->nullable();
            $table->foreignId('cash_collected_by')->nullable()->constrained('users');
            $table->timestamp('cash_handed_to_laundry_at')->nullable();
            $table->foreignId('cash_handed_to_laundry_by')->nullable()->constrained('users');
            $table->unsignedTinyInteger('code_attempts')->default(0);
            $table->timestamp('code_locked_until')->nullable();
            $table->json('photos')->nullable();
            $table->text('condition_notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_pickups');
    }
};
