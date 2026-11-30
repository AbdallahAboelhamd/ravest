<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_zones', function (Blueprint $table): void {
            $table->id();
            $table->string('city');
            $table->string('district');
            $table->decimal('center_lat', 10, 7);
            $table->decimal('center_lng', 10, 7);
            $table->decimal('radius_km', 8, 2);
            $table->decimal('pickup_fee', 10, 2)->default(0);
            $table->decimal('delivery_fee', 10, 2)->default(0);
            $table->json('polygon')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['city', 'district']);
            $table->index(['is_active', 'city']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_zones');
    }
};
