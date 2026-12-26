<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScanReport extends Model
{
    protected $fillable = [
        'uuid',
        'type',
        'title',
        'filename',
        'pdf_path',
        'pdf_base64',
        'excluded_pages',
        'word_count',
        'overall_ai_score',
        'ai_pure_score',
        'ai_humanized_score',
        'external_api_score',
        'engines_result',
        'primary_sources',
        'paragraphs_result',
        'image_forensics',
        'image_preview',
        'ela_preview',
    ];

    protected $casts = [
        'engines_result' => 'array',
        'primary_sources' => 'array',
        'paragraphs_result' => 'array',
        'image_forensics' => 'array',
    ];
}
