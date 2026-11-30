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
        Schema::create('payout_accounts', function (Blueprint $table) {
            $table->id();
            // Polymorphic owner (driver|laundry) — deliberately no real FK,
            // ownership is enforced in code.
            $table->string('owner_type');
            $table->unsignedBigInteger('owner_id');
            $table->string('type');
            // Encrypted at the model cast level (Laravel encrypted cast).
            $table->text('account_number');
            $table->string('bank_name')->nullable();
            $table->text('account_holder_name');
            $table->string('iban_last4', 4)->nullable();
            $table->string('iban_hash')->nullable();
            $table->string('currency', 3)->default('SAR');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_verified')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            // 1 or NULL only — NULL keeps historical rows out of the UNIQUE conflict.
            $table->boolean('is_current')->nullable();
            $table->timestamps();

            $table->unique(['owner_type', 'owner_id', 'is_current']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payout_accounts');
    }
};
