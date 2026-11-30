<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_id')->constrained();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('order_id')->constrained();
            $table->timestamp('redeemed_at')->useCurrent();
            $table->timestamp('released_at')->nullable();
            $table->unique(['offer_id', 'user_id', 'order_id']);
            $table->index(['offer_id', 'user_id', 'released_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_redemptions');
    }
};
