<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broadcasts', function (Blueprint $table) {
            $table->id();
            $table->string('title_ar');
            $table->string('title_en');
            $table->text('body_ar');
            $table->text('body_en');
            $table->json('data')->nullable();
            $table->string('audience'); // customer | driver | laundry | all
            $table->foreignId('zone_id')->nullable()->constrained('service_zones')->nullOnDelete();
            $table->string('status')->default('draft'); // draft | sending | sent
            $table->unsignedInteger('sent_count')->default(0);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'audience']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcasts');
    }
};
