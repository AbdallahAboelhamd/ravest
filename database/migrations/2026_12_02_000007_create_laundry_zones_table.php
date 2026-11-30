<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laundry_zones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('laundry_id')->constrained();
            $table->foreignId('service_zone_id')->constrained();
            $table->decimal('extra_fee', 10, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['laundry_id', 'service_zone_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laundry_zones');
    }
};
