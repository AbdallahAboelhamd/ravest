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
        Schema::create('daily_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            // platform|laundry|zone
            $table->string('scope');
            // scope_id has no FK by design (polymorphic scope).
            // Kept nullable per the ERD; platform rows use NULL and idempotency is
            // enforced in code (updateOrCreate), since MySQL allows duplicate NULLs in UNIQUE.
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->unsignedInteger('orders_count')->default(0);
            $table->unsignedInteger('completed_count')->default(0);
            $table->unsignedInteger('cancelled_count')->default(0);
            $table->decimal('gmv', 10, 2)->default(0);
            $table->decimal('platform_commission', 10, 2)->default(0);
            $table->decimal('driver_earnings', 10, 2)->default(0);
            $table->decimal('laundry_earnings', 10, 2)->default(0);
            $table->timestamps();

            $table->unique(['date', 'scope', 'scope_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_stats');
    }
};
