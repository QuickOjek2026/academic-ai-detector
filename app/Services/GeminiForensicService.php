<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Layer-2 Qualitative Forensic AI Detector powered by Google Gemini API
 * Follows the exact `academic-ai-detector` skill rubric (indicators-id-en.md):
 * - Detects pure LLM prose AND aggressively AI-Humanized academic writing
 * - Spots style shifts between chapters, artificial first-person injections ("Bagi saya/Menurut saya"),
 *   punchy aphorism closers, zero-cliché anomalies, and symmetrical LLM structures
 * - Returns paragraph-level flags + overall calibrated percentage in strict JSON
 */
class GeminiForensicService
{
    public const DEFAULT_MODEL = 'gemini-3.5-flash-lite';

    private const FALLBACK_MODELS = [
        'gemini-3.5-flash-lite',
        'gemini-3.5-flash',
        'gemini-flash-latest',
        'gemini-3.1-flash-lite',
        'gemini-flash-lite-latest',
    ];

    public function analyze(array $paragraphs, string $apiKey, ?string $model = null): array
    {
        $apiKey = trim($apiKey);
        if ($apiKey === '') {
            return ['status' => 'unconfigured'];
        }

        $primaryModel = trim((string) ($model ?: env('GEMINI_MODEL', self::DEFAULT_MODEL)));
        if (in_array($primaryModel, ['gemini-2.5-flash', 'gemini-2.0-flash', 'gemini-1.5-flash'], true)) {
            $primaryModel = self::DEFAULT_MODEL;
        }

        $modelsToTry = array_values(array_unique(array_merge([$primaryModel], self::FALLBACK_MODELS)));

        // Collect narrative paragraphs (word_count >= 18) with their original index
        $candidates = [];
        $charBudget = 0;
        foreach ($paragraphs as $p) {
            if (($p['word_count'] ?? 0) < 18) {
                continue;
            }
            $snippet = mb_substr($p['text'], 0, 900);
            if ($charBudget + mb_strlen($snippet) > 36000) {
                break;
            }
            $candidates[] = "[P{$p['index']}] {$snippet}";
            $charBudget += mb_strlen($snippet);
        }

        if (empty($candidates)) {
            return ['status' => 'skipped', 'note' => 'Tidak ada paragraf narasi yang cukup panjang untuk audit LLM.'];
        }

        $joinedText = implode("\n\n", $candidates);

        // Deterministic content-hash cache: identical document + excluded pages ALWAYS returns consistent result
        $cacheKey = 'gemini_cache/' . hash('sha256', $joinedText) . '.json';
        try {
            if (Storage::disk('local')->exists($cacheKey)) {
                $cached = json_decode(Storage::disk('local')->get($cacheKey), true);
                if (is_array($cached) && ($cached['status'] ?? '') === 'live') {
                    return $cached;
                }
            }
        } catch (\Throwable $e) {
            // Read-only serverless filesystem
        }

        $systemPrompt = <<<PROMPT
Anda adalah auditor forensik tulisan AI akademik (skripsi, laporan akhir, tesis, jurnal) berbahasa Indonesia dan Inggris.
Tugas Anda: analisis paragraf bernomor [P1], [P2], dst. berikut secara objektif, KONSISTEN, dan DETERMINISTIK untuk mendeteksi:
1. Tulisan Full AI (ai_pure): bahasa ensiklopedis mulus, struktur paralel sangat simetris, frasa klise AI, transisi mekanis.
2. Tulisan AI Humanizer (ai_humanized): teks AI yang diparafrase agar lolos detektor (sisipan opini "Bagi saya/Menurut saya" di tinjauan pustaka, pola "Di atas kertas..., padahal...", pertanyaan retoris pendek, aforisme penutup paragraf, kontras gaya tajam/style shift antar-subbab, atau anomali zero-cliché).
3. Pengaman False Positive: jangan tandai paragraf yang murni berisi data observasi lapangan/wawancara nyata atau kutipan formal wajar tanpa pola AI.

Rubrik Kalibrasi Skor Wajib (agar stabil & konsisten):
- 0%–20%: Mayoritas tulisan manusia asli (observasi lapangan spesifik, tanpa pola humanizer/AI).
- 21%–45%: Sebagian kecil dibantu AI/parafrase.
- 46%–70%: Campuran signifikan antara AI murni dan AI-humanized.
- 71%–95%: Dominan dibuat AI atau diproses AI-humanizer secara sistematis di hampir seluruh bab.

Keluarkan HANYA JSON valid dengan skema persis berikut (pastikan ai_pure_pct + ai_humanized_pct <= 100, keduanya saling terpisah dan jumlahnya adalah persentase total AI):
{
  "ai_pure_pct": <integer 0-100, persentase porsi dokumen yang Full AI / AI murni>,
  "ai_humanized_pct": <integer 0-100, persentase porsi dokumen yang AI Humanizer / parafrase AI>,
  "overall_ai_score": <integer 0-100, sama dengan ai_pure_pct + ai_humanized_pct>,
  "summary": "<ringkasan forensik 1-2 kalimat dalam bahasa Indonesia>",
  "flagged_paragraphs": [
    {
      "index": <integer nomor P>,
      "level": "high" | "med",
      "score": <integer 40-98>,
      "category": "ai_pure" | "ai_humanized",
      "reason": "<alasan singkat spesifik dalam bahasa Indonesia>"
    }
  ]
}
PROMPT;

        $lastError = 'Tidak ada model Gemini yang merespons.';

        foreach ($modelsToTry as $modelName) {
            $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$modelName}:generateContent?key=" . urlencode($apiKey);

            try {
                $resp = Http::timeout(60)->post($endpoint, [
                    'systemInstruction' => [
                        'parts' => [['text' => $systemPrompt]],
                    ],
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [['text' => "Audit paragraf dokumen akademik berikut:\n\n" . $joinedText]],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.0,
                        'topK' => 1,
                        'seed' => 42,
                        'responseMimeType' => 'application/json',
                    ],
                ]);

                if (!$resp->successful()) {
                    $status = $resp->status();
                    $errMsg = $resp->json('error.message') ?? ("HTTP {$status}");
                    $lastError = "Gemini ({$modelName}): {$errMsg}";
                    // Retry next fallback model on 503/429/404/400 model unavailability
                    if (in_array($status, [400, 404, 429, 500, 503], true)) {
                        continue;
                    }
                    return ['status' => 'error', 'note' => $lastError];
                }

                $rawText = (string) ($resp->json('candidates.0.content.parts.0.text') ?? '');
                $rawText = preg_replace('/^```json\s*|\s*```$/i', '', trim($rawText));
                $parsed = json_decode($rawText, true);

                if (!is_array($parsed) || !isset($parsed['overall_ai_score'])) {
                    $lastError = "Respons JSON dari {$modelName} tidak valid.";
                    continue;
                }

                $result = [
                    'status' => 'live',
                    'model' => $modelName,
                    'overall_ai_score' => max(0, min(100, (int) $parsed['overall_ai_score'])),
                    'ai_pure_pct' => max(0, min(100, (int) ($parsed['ai_pure_pct'] ?? 0))),
                    'ai_humanized_pct' => max(0, min(100, (int) ($parsed['ai_humanized_pct'] ?? 0))),
                    'summary' => (string) ($parsed['summary'] ?? ''),
                    'flagged_paragraphs' => is_array($parsed['flagged_paragraphs'] ?? null) ? $parsed['flagged_paragraphs'] : [],
                ];

                try {
                    Storage::disk('local')->put($cacheKey, json_encode($result, JSON_PRETTY_PRINT));
                } catch (\Throwable $e) {
                    // Read-only serverless filesystem
                }

                return $result;
            } catch (\Throwable $e) {
                $lastError = "Gagal menghubungi {$modelName}: " . $e->getMessage();
                continue;
            }
        }

        return [
            'status' => 'error',
            'note' => $lastError,
        ];
    }
}
