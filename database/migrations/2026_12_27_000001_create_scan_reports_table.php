<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('scan_reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('type', 20)->default('text'); // text | image
            $table->string('title');
            $table->string('filename')->nullable();
            $table->unsignedInteger('word_count')->default(0);
            $table->unsignedTinyInteger('overall_ai_score')->default(0);
            $table->unsignedTinyInteger('ai_pure_score')->default(0);
            $table->unsignedTinyInteger('ai_humanized_score')->default(0);
            $table->unsignedTinyInteger('external_api_score')->nullable();
            $table->json('engines_result')->nullable();
            $table->json('primary_sources')->nullable();
            $table->json('paragraphs_result')->nullable();
            $table->json('image_forensics')->nullable();
            $table->longText('image_preview')->nullable();
            $table->longText('ela_preview')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_reports');
    }
};
