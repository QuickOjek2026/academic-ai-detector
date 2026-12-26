<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('scan_reports', function (Blueprint $table) {
            $table->longText('pdf_base64')->nullable()->after('pdf_path');
        });
    }

    public function down(): void
    {
        Schema::table('scan_reports', function (Blueprint $table) {
            $table->dropColumn('pdf_base64');
        });
    }
};
