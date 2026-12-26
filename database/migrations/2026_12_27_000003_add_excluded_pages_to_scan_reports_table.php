<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('scan_reports', function (Blueprint $table) {
            $table->string('excluded_pages')->nullable()->after('pdf_path');
        });
    }

    public function down(): void
    {
        Schema::table('scan_reports', function (Blueprint $table) {
            $table->dropColumn('excluded_pages');
        });
    }
};
