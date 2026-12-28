<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Layer-2 Qualitative Forensic AI Detector powered by Google Gemini API
 * Follows the exact `academic-ai-detector` skill rubric (indicators-id-en.md):
 * - Detects pure LLM prose AND aggressively AI-Humanized academic writing
 * - Locks strictly to the Gemini Flash-Lite family (never falls back to different-bias models)
 * - Chunks long documents (<= 35 paragraphs / 28k chars per chunk) so 60+ page theses
 *   never time out or truncate flagged_paragraphs
 */
class GeminiForensicService
{
    public const DEFAULT_MODEL = 'gemini-3.5-flash-lite';

    // Strictly Lite-family fallbacks so scoring behavior never jumps across model tiers
    private const FALLBACK_MODELS = [
        'gemini-3.5-flash-lite',
        'gemini-flash-lite-latest',
        'gemini-3.1-flash-lite',
    ];

    public function analyze(array $paragraphs, string $apiKey, ?string $model = null, array $pageMeta = []): array
    {
        $apiKey = trim($apiKey);
        if ($apiKey === '') {
            return ['status' => 'unconfigured'];
        }

        $primaryModel = trim((string) ($model ?: env('GEMINI_MODEL', self::DEFAULT_MODEL)));
        if (in_array($primaryModel, ['gemini-2.5-flash', 'gemini-2.0-flash', 'gemini-1.5-flash', 'gemini-3.5-flash'], true)) {
            $primaryModel = self::DEFAULT_MODEL;
        }

        $modelsToTry = array_values(array_unique(array_merge([$primaryModel], self::FALLBACK_MODELS)));

        // Collect ALL narrative paragraphs (word_count >= 15) across ALL included pages
        $allEligible = [];
        foreach ($paragraphs as $p) {
            if (($p['word_count'] ?? 0) < 15) {
                continue;
            }
            $allEligible[] = "[P{$p['index']}] " . mb_substr($p['text'], 0, 1200);
        }

        if (empty($allEligible)) {
            return ['status' => 'skipped', 'note' => 'Tidak ada paragraf narasi yang cukup panjang untuk audit LLM.'];
        }

        $pageScopeNote = '';
        if (!empty($pageMeta['excluded_ranges']) && !empty($pageMeta['included_ranges'])) {
            $incCount = count($pageMeta['included_pages'] ?? []);
            $excCount = count($pageMeta['excluded_pages'] ?? []);
            $totPages = (int) ($pageMeta['total_pages'] ?? ($incCount + $excCount));
            $pageScopeNote = "\n\nCAKUPAN HALAMAN (WAJIB DIPATUHI): Dari total {$totPages} halaman PDF, {$excCount} halaman ({$pageMeta['excluded_ranges']}) DIKECUALIKAN dan sudah dibuang sepenuhnya. Teks di bawah ini HANYA berisi {$incCount} halaman yang dianalisis (Hal. {$pageMeta['included_ranges']}). Evaluasi setiap paragraf yang dikirim secara lengkap.";
        }

        $fullJoined = implode("\n\n", $allEligible);
        $contentHash = hash('sha256', $fullJoined . '|' . $pageScopeNote);
        $cacheKey = 'gemini_cache/v5_' . $contentHash . '.json';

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

        // Split into balanced chunks (max 35 paragraphs or 28,000 chars per chunk)
        $chunks = [];
        $currentChunk = [];
        $currentChars = 0;
        foreach ($allEligible as $item) {
            $len = mb_strlen($item);
            if (!empty($currentChunk) && (count($currentChunk) >= 35 || ($currentChars + $len) > 28000)) {
                $chunks[] = implode("\n\n", $currentChunk);
                $currentChunk = [];
                $currentChars = 0;
            }
            $currentChunk[] = $item;
            $currentChars += $len;
        }
        if (!empty($currentChunk)) {
            $chunks[] = implode("\n\n", $currentChunk);
        }
        // Cap at 6 chunks (up to ~210 paragraphs / 168k chars) to stay fast within Vercel 60s limit
        $chunks = array_slice($chunks, 0, 6);

        $systemPrompt = <<<PROMPT
Anda adalah auditor forensik tulisan AI akademik (skripsi, laporan akhir, tesis, jurnal) berbahasa Indonesia dan Inggris.
Tugas Anda: analisis SETIAP paragraf bernomor [P1], [P2], dst. berikut secara objektif, KONSISTEN, dan DETERMINISTIK untuk mendeteksi:
1. Tulisan Full AI (ai_pure): bahasa ensiklopedis mulus, struktur paralel sangat simetris, frasa klise AI, transisi mekanis, pola poin/penjelasan generatif berulang.
2. Tulisan AI Humanizer (ai_humanized): teks AI yang diparafrase agar lolos detektor (sisipan opini "Bagi saya/Menurut saya" di tinjauan pustaka, pola "Di atas kertas..., padahal...", pertanyaan retoris pendek, aforisme penutup paragraf, kontras gaya tajam/style shift antar-subbab, atau anomali zero-cliché).
3. Tabel Teks Konseptual (BMC, SWOT, Matriks Strategi, Perancangan): deteksi blok tabel yang berisi pola simetris generatif AI (jumlah item & panjang baris seragam, ritme daftar "A, B, C, dan D." berulang di hampir semua baris); jangan tandai tabel murni angka laporan keuangan.
4. Pengaman False Positive: jangan tandai paragraf yang murni berisi data observasi lapangan/wawancara nyata atau kutipan formal wajar tanpa pola AI.

Keluarkan HANYA JSON valid dengan skema persis berikut. WAJIB daftarkan SEMUA nomor paragraf [P...] yang terindikasi ai_pure atau ai_humanized di dalam `flagged_paragraphs` (jangan hanya contoh sebagian, karena persentase dihitung persis per-kata dari daftar `flagged_paragraphs`). Buat `reason` singkat maksimal 10 kata agar JSON ringkas dan lengkap:
{
  "summary": "<ringkasan forensik 1-2 kalimat dalam bahasa Indonesia>",
  "flagged_paragraphs": [
    {
      "index": <integer nomor P>,
      "level": "high" | "med",
      "score": <integer 40-98>,
      "category": "ai_pure" | "ai_humanized",
      "reason": "<alasan singkat maks 10 kata dalam bahasa Indonesia>"
    }
  ]
}
PROMPT;

        $mergedFlagged = [];
        $summaries = [];
        $usedModel = $primaryModel;
        $anySuccess = false;
        $lastError = 'Tidak ada model Gemini yang merespons.';

        foreach ($chunks as $chunkIdx => $chunkText) {
            $chunkLabel = count($chunks) > 1
                ? "Audit SEMUA paragraf dokumen akademik berikut (Bagian " . ($chunkIdx + 1) . " dari " . count($chunks) . "):\n\n"
                : "Audit SEMUA paragraf dokumen akademik berikut:\n\n";

            $chunkRes = $this->callGeminiChunk(
                $modelsToTry,
                $apiKey,
                $systemPrompt . $pageScopeNote,
                $chunkLabel . $chunkText
            );

            if ($chunkRes['ok']) {
                $anySuccess = true;
                $usedModel = $chunkRes['model'];
                if (!empty($chunkRes['summary'])) {
                    $summaries[] = $chunkRes['summary'];
                }
                foreach ($chunkRes['flagged_paragraphs'] as $fp) {
                    if (isset($fp['index'])) {
                        $mergedFlagged[(int) $fp['index']] = $fp;
                    }
                }
            } else {
                $lastError = $chunkRes['error'];
            }
        }

        if (!$anySuccess) {
            return [
                'status' => 'error',
                'note' => $lastError,
            ];
        }

        $result = [
            'status' => 'live',
            'model' => $usedModel,
            'content_hash' => $contentHash,
            'summary' => $summaries[0] ?? '',
            'flagged_paragraphs' => array_values($mergedFlagged),
        ];

        try {
            Storage::disk('local')->put($cacheKey, json_encode($result, JSON_PRETTY_PRINT));
        } catch (\Throwable $e) {
            // Read-only serverless filesystem
        }

        return $result;
    }

    private function callGeminiChunk(array $modelsToTry, string $apiKey, string $sysPrompt, string $userPrompt): array
    {
        $lastError = 'Tidak ada model Gemini yang merespons.';

        foreach ($modelsToTry as $modelIdx => $modelName) {
            $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$modelName}:generateContent?key=" . urlencode($apiKey);
            $attempts = ($modelIdx === 0) ? 3 : 1;

            for ($attempt = 1; $attempt <= $attempts; $attempt++) {
                try {
                    $resp = Http::timeout(40)->post($endpoint, [
                        'systemInstruction' => [
                            'parts' => [['text' => $sysPrompt]],
                        ],
                        'contents' => [
                            [
                                'role' => 'user',
                                'parts' => [['text' => $userPrompt]],
                            ],
                        ],
                        'generationConfig' => [
                            'temperature' => 0.0,
                            'topK' => 1,
                            'seed' => 42,
                            'maxOutputTokens' => 8192,
                            'responseMimeType' => 'application/json',
                        ],
                    ]);

                    if (!$resp->successful()) {
                        $status = $resp->status();
                        $errMsg = $resp->json('error.message') ?? ("HTTP {$status}");
                        $lastError = "Gemini ({$modelName}): {$errMsg}";
                        if ($attempt < $attempts && in_array($status, [429, 500, 503], true)) {
                            usleep($attempt * 600000);
                            continue;
                        }
                        if (in_array($status, [400, 404, 429, 500, 503], true)) {
                            break;
                        }
                        return ['ok' => false, 'error' => $lastError];
                    }

                    $rawText = (string) ($resp->json('candidates.0.content.parts.0.text') ?? '');
                    $rawText = preg_replace('/^```json\s*|\s*```$/i', '', trim($rawText));
                    $parsed = json_decode($rawText, true);

                    if (!is_array($parsed) || !isset($parsed['flagged_paragraphs'])) {
                        $lastError = "Respons JSON dari {$modelName} tidak valid.";
                        continue;
                    }

                    return [
                        'ok' => true,
                        'model' => $modelName,
                        'summary' => (string) ($parsed['summary'] ?? ''),
                        'flagged_paragraphs' => is_array($parsed['flagged_paragraphs']) ? $parsed['flagged_paragraphs'] : [],
                    ];
                } catch (\Throwable $e) {
                    $lastError = "Gagal menghubungi {$modelName}: " . $e->getMessage();
                    if ($attempt < $attempts) {
                        usleep($attempt * 500000);
                        continue;
                    }
                    break;
                }
            }
        }

        return ['ok' => false, 'error' => $lastError];
    }
}
