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
        Schema::create('policies', function (Blueprint $table) {
            $table->id();
            // Versioned content: a new version is a new row for the same slug,
            // so slug alone is NOT unique — UNIQUE(slug, version) instead.
            $table->string('slug');
            $table->string('title_ar');
            $table->string('title_en');
            $table->longText('content_ar');
            $table->longText('content_en');
            $table->string('version');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('effective_from')->nullable();
            // 1 or NULL only — NULL keeps older versions out of the way of the current one.
            $table->boolean('is_current')->nullable();
            $table->timestamps();

            $table->unique(['slug', 'version']);
            $table->index(['slug', 'is_current']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('policies');
    }
};
