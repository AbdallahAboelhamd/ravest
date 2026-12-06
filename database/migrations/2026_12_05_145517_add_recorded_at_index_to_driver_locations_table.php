<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The composite (driver_id, recorded_at) index cannot serve the retention
     * sweep, which filters on recorded_at alone and would otherwise full-scan
     * a table that grows with every driver ping.
     */
    public function up(): void
    {
        Schema::table('driver_locations', function (Blueprint $table): void {
            $table->index('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::table('driver_locations', function (Blueprint $table): void {
            $table->dropIndex(['recorded_at']);
        });
    }
};
