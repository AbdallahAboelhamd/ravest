<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laundry_staff', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('laundry_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('role', 24)->default('staff');
            $table->json('permissions')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['laundry_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laundry_staff');
    }
};
