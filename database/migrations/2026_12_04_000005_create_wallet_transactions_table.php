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
        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('type');
            $table->string('reason');
            $table->string('reference_type');
            $table->unsignedBigInteger('reference_id');
            $table->decimal('balance_after', 10, 2);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('created_at')->nullable();

            // Append-only money ledger idempotency key. Explicit short name —
            // the auto-generated name exceeds MySQL's 64-char identifier limit.
            $table->unique(['wallet_id', 'reference_type', 'reference_id', 'reason'], 'wt_ref_unique');
            $table->index(['wallet_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
    }
};
