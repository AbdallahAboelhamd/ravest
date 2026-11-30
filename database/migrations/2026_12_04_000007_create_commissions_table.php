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
        // Cash model v0.2 (docs/module-contracts.md §0.2): the platform earns a
        // fixed admin-set platform fee, so this table is currently UNUSED. It
        // stays for future %-based commission schemes (pending client decision).
        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            $table->string('scope');
            $table->string('type');
            $table->decimal('value', 10, 2);
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('laundry_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('effective_from');
            $table->timestamp('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['laundry_id', 'category_id', 'effective_from']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('commissions');
    }
};
