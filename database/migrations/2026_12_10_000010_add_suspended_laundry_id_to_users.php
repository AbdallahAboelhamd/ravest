<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Marks accounts suspended *because of* a laundry suspension, so
            // reactivation restores exactly those — never a fraud/abuse ban.
            $table->unsignedBigInteger('suspended_laundry_id')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('suspended_laundry_id');
        });
    }
};
