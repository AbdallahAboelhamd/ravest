<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained();
            $table->foreignId('driver_assignment_id')->nullable()->constrained();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('signature_url')->nullable();
            $table->unsignedTinyInteger('code_attempts')->default(0);
            $table->timestamp('code_locked_until')->nullable();
            $table->json('photos')->nullable();
            $table->timestamp('cash_handed_to_laundry_at')->nullable();
            $table->foreignId('cash_handed_to_laundry_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_deliveries');
    }
};
