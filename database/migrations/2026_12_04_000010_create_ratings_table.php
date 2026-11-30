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
        Schema::create('ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('rater_type');
            $table->foreignId('rater_id')->constrained('users')->restrictOnDelete();
            // Polymorphic target (laundry|driver) — no real FK possible across two tables;
            // laundries/drivers rating aggregates are updated via the RatingSubmitted event.
            $table->string('target_type');
            $table->unsignedBigInteger('target_id');
            $table->unsignedTinyInteger('score');
            $table->text('comment')->nullable();
            $table->timestamp('created_at')->nullable();

            // One rating per (order, rater, target type), only after delivered (enforced in code).
            $table->unique(['order_id', 'rater_type', 'target_type']);
            $table->index(['target_type', 'target_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ratings');
    }
};
