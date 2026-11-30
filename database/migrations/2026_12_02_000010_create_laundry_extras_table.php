<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laundry_extras', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('laundry_id')->constrained();
            $table->string('name_ar');
            $table->string('name_en');
            $table->decimal('price', 10, 2);
            $table->string('pricing_unit', 24);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['laundry_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laundry_extras');
    }
};
