<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained();
            $table->foreignId('garment_type_id')->nullable()->constrained();
            $table->string('garment_name_ar')->nullable();
            $table->string('garment_name_en')->nullable();
            $table->string('name_ar');
            $table->string('name_en');
            $table->decimal('quantity', 8, 3)->default(1);
            $table->decimal('actual_quantity', 8, 3)->nullable();
            $table->string('unit', 16);
            $table->decimal('unit_price', 10, 2);
            $table->decimal('line_total', 10, 2);
            $table->text('notes')->nullable();
            $table->decimal('weight_kg', 8, 3)->nullable();
            $table->decimal('actual_weight_kg', 8, 3)->nullable();
            $table->timestamps();
            $table->index(['order_id', 'service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
