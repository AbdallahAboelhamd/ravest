<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // City/district picked on the map during onboarding — the admin
            // panel filters customers by these. Nullable: legacy accounts and
            // clients that skip the step still register.
            $table->string('city', 100)->nullable()->after('locale');
            $table->string('district', 100)->nullable()->after('city');
            $table->decimal('lat', 10, 7)->nullable()->after('district');
            $table->decimal('lng', 10, 7)->nullable()->after('lat');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['city', 'district', 'lat', 'lng']);
        });
    }
};
