<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('driver_id')->constrained();
            $table->string('leg', 16);
            $table->string('status', 24)->default('assigned');
            $table->unsignedTinyInteger('is_active')->nullable()->default(1);
            $table->string('assigned_by', 16);
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users');
            $table->foreignId('offer_id')->nullable()->constrained('driver_job_offers');
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by_role', 24)->nullable();
            $table->text('cancel_reason')->nullable();
            $table->boolean('driver_compensable')->nullable();
            $table->decimal('trip_fee_snapshot', 10, 2);
            $table->timestamp('trip_fee_paid_at')->nullable();
            $table->timestamp('trip_fee_confirmed_at')->nullable();
            $table->decimal('distance_km', 8, 2)->nullable();
            $table->string('distance_source', 32)->nullable();
            $table->decimal('weight_kg', 8, 3)->nullable();
            $table->timestamp('earned_calculated_at')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'leg', 'is_active']);
            $table->index(['driver_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_assignments');
    }
};
