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
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->foreignId('payout_account_id')->constrained('payout_accounts')->restrictOnDelete();
            $table->json('payout_account_snapshot');
            // Polymorphic payee (driver|laundry) — no real FK by design.
            $table->string('payee_type');
            $table->unsignedBigInteger('payee_id');
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3)->default('SAR');
            $table->string('status');
            $table->timestamp('requested_at');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            // REQUIRED when status = paid (enforced in code).
            $table->string('reference')->nullable();
            $table->string('failure_reason')->nullable();
            $table->string('batch_reference')->nullable();
            $table->timestamps();

            $table->index(['wallet_id', 'status']);
            $table->index(['payee_type', 'payee_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payouts');
    }
};
