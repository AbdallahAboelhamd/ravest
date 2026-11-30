<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('laundry_id')->constrained();
            $table->foreignId('service_id')->constrained();
            $table->foreignId('garment_type_id')->nullable()->constrained();
            $table->decimal('price', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['service_id', 'garment_type_id']);
            $table->index(['laundry_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_prices');
    }
};
