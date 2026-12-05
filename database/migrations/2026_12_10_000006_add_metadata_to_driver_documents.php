<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('driver_documents', function (Blueprint $table): void {
            $table->string('file_back_path')->nullable()->after('file_path');
            $table->string('document_number')->nullable()->after('file_back_path');
            $table->date('issued_at')->nullable()->after('document_number');
            $table->unsignedSmallInteger('birth_year')->nullable()->after('issued_at');
        });
    }

    public function down(): void
    {
        Schema::table('driver_documents', function (Blueprint $table): void {
            $table->dropColumn(['file_back_path', 'document_number', 'issued_at', 'birth_year']);
        });
    }
};
