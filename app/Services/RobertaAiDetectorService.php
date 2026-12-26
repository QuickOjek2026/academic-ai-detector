<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * Best-in-Class Local AI Detector Ensemble (SlopTotal Architecture)
 *
 * Combines 3 independent detection layers:
 * 1. Neural Classifier #1: onnx-community/tmr-ai-text-detector-ONNX (RoBERTa — SlopTotal classifier_tmr)
 * 2. Neural Classifier #2: onnx-community/chatgpt-detector-roberta-ONNX (RoBERTa — SlopTotal classifier_chatgpt)
 * 3. Indonesian/English Academic Stylometry & Anti-Humanizer Calibrator
 */
class RobertaAiDetectorService
{
    public const MODEL_NAME = 'SlopTotal Neural Ensemble (TMR-RoBERTa + ChatGPT-RoBERTa + Stylometry)';

    private const AI_CLICHES = [
        'dalam era digital', 'di era digital', 'seiring dengan perkembangan',
        'tidak dapat dipungkiri bahwa', 'memainkan peran penting', 'memainkan peran krusial',
        'hal ini menunjukkan bahwa', 'secara keseluruhan dapat disimpulkan',
        'penting untuk dicatat', 'penting untuk memahami', 'menavigasi tantangan',
        'menyoroti pentingnya', 'menggali lebih dalam', 'membuka potensi',
        'wawasan berharga', 'mendorong inovasi', 'lanskap digital', 'lanskap bisnis',
        'secara komprehensif', 'secara holistik', 'secara signifikan', 'secara optimal',
        'tidak hanya', 'tetapi juga', 'bukan sekadar', 'melainkan',
        "in today's rapidly evolving", 'it is worth noting', 'delve into',
        'plays a pivotal role', 'underscores the importance', 'foster innovation',
        'comprehensive', 'holistic', 'tapestry', 'testament to', 'furthermore', 'moreover',
    ];

    private const HUMANIZER_TELLS = [
        'bagi saya,', 'menurut saya,', 'di atas kertas', 'bagus? jelas bagus',
        'buat apa meneliti', 'kalau anda berniat', 'anda bisa membuat',
        'bikin bingung', 'bikin kaget', 'prinsipnya sederhana:',
        'bukan jaminan laba', 'belum tentu tanda', 'bukan urusan teknis semata',
    ];

    public function analyze(string $text): array
    {
        $rawParagraphs = preg_split('/\r?\n\s*\r?\n+/', trim($text)) ?: [];
        $cleanParagraphs = [];
        foreach ($rawParagraphs as $p) {
            $t = trim(preg_replace('/\s+/u', ' ', $p));
            if ($t !== '') {
                $cleanParagraphs[] = $t;
            }
        }

        if (empty($cleanParagraphs)) {
            return $this->emptyResult();
        }

        // Smart chunking for large PDFs (e.g. 60-page skripsi):
        // Group paragraphs into ~250-word chunks (max 35 neural passes) so even a full thesis finishes in ~10-18s!
        $toScore = array_slice($cleanParagraphs, 0, 250);
        $chunks = [];
        $paraToChunk = [];
        $currentChunkText = '';
        $currentChunkWords = 0;

        foreach ($toScore as $idx => $paraText) {
            $wCount = str_word_count($paraText);
            if ($wCount < 12) {
                $paraToChunk[$idx] = null;
                continue;
            }
            if (count($toScore) <= 25) {
                $paraToChunk[$idx] = count($chunks);
                $chunks[] = $paraText;
                continue;
            }

            if ($currentChunkWords > 0 && ($currentChunkWords + $wCount > 240)) {
                $chunks[] = trim($currentChunkText);
                $currentChunkText = '';
                $currentChunkWords = 0;
            }
            if (count($chunks) >= 35) {
                $paraToChunk[$idx] = count($chunks) - 1;
                continue;
            }
            $paraToChunk[$idx] = count($chunks);
            $currentChunkText .= ($currentChunkText === '' ? '' : ' ') . $paraText;
            $currentChunkWords += $wCount;
        }
        if ($currentChunkText !== '' && count($chunks) < 35) {
            $chunks[] = trim($currentChunkText);
        }

        $workerData = !empty($chunks) ? $this->callNeuralWorker($chunks) : ['results' => []];
        $scoredChunks = $workerData['results'] ?? [];

        $paragraphs = [];
        $totalWords = 0;
        $analyzedWords = 0;
        $weightedFinalSum = 0.0;
        $weightedTmrSum = 0.0;
        $weightedRobSum = 0.0;
        $weightedStyloSum = 0.0;

        $sourceWords = [
            1 => 0, // TMR + RoBERTa Neural High AI
            2 => 0, // Neural Moderate AI
            3 => 0, // Stylometry / Anti-Humanizer (ID & EN)
        ];

        foreach ($toScore as $idx => $paraText) {
            $wCount = str_word_count($paraText);
            $totalWords += $wCount;

            $chunkIdx = $paraToChunk[$idx] ?? null;
            $item = $chunkIdx !== null ? ($scoredChunks[$chunkIdx] ?? null) : null;
            $skipped = ($chunkIdx === null || $wCount < 12);
            if ($skipped) {
                $paragraphs[] = [
                    'index' => $idx + 1,
                    'text' => $paraText,
                    'word_count' => $wCount,
                    'risk_score' => 0,
                    'level' => 'none',
                    'source_id' => null,
                    'reasons' => [],
                ];
                continue;
            }

            $tmrProb = (int) ($item['tmr_prob'] ?? 0);
            $robProb = (int) ($item['roberta_prob'] ?? 0);
            $neuralProb = (int) ($item['ai_prob'] ?? round($tmrProb * 0.55 + $robProb * 0.45));

            $stylo = $this->scoreStylometryAndHumanizer($paraText);
            $styloProb = $stylo['score'];

            // Calibrated ensemble: neural dominates when confident; stylometry/anti-humanizer boosts Indonesian & humanized passages
            $finalProb = $styloProb >= 55
                ? (int) min(98, round(max($neuralProb, $neuralProb * 0.55 + $styloProb * 0.45)))
                : (int) min(98, round($neuralProb * 0.78 + $styloProb * 0.22));

            $analyzedWords += $wCount;
            $weightedFinalSum += ($finalProb * $wCount);
            $weightedTmrSum += ($tmrProb * $wCount);
            $weightedRobSum += ($robProb * $wCount);
            $weightedStyloSum += ($styloProb * $wCount);

            $level = 'none';
            $sourceId = null;
            $reasons = [];

            if ($finalProb >= 60) {
                $level = 'high';
                if ($styloProb >= 55 && $neuralProb < 50) {
                    $sourceId = 3;
                    $sourceWords[3] += $wCount;
                    $reasons[] = "Stylometry/Anti-Humanizer ({$styloProb}%): " . implode(', ', $stylo['notes']);
                } else {
                    $sourceId = 1;
                    $sourceWords[1] += $wCount;
                    $reasons[] = "Neural Ensemble: TMR {$tmrProb}% • RoBERTa {$robProb}%";
                }
            } elseif ($finalProb >= 38) {
                $level = 'med';
                if ($styloProb > $neuralProb) {
                    $sourceId = 3;
                    $sourceWords[3] += $wCount;
                    $reasons[] = "Indikasi Campuran/Humanizer ({$finalProb}%): " . implode(', ', $stylo['notes']);
                } else {
                    $sourceId = 2;
                    $sourceWords[2] += $wCount;
                    $reasons[] = "Neural Sedang: TMR {$tmrProb}% • RoBERTa {$robProb}%";
                }
            }

            $paragraphs[] = [
                'index' => $idx + 1,
                'text' => $paraText,
                'word_count' => $wCount,
                'risk_score' => $finalProb,
                'level' => $level,
                'source_id' => $sourceId,
                'reasons' => $reasons,
            ];
        }

        $denom = max(1, $analyzedWords);
        $overallScore = (int) min(100, max(0, round($weightedFinalSum / $denom)));
        $tmrAvg = (int) round($weightedTmrSum / $denom);
        $robAvg = (int) round($weightedRobSum / $denom);
        $styloAvg = (int) round($weightedStyloSum / $denom);

        $primarySources = [];
        $s1 = (int) round(($sourceWords[1] / $denom) * 100);
        $s2 = (int) round(($sourceWords[2] / $denom) * 100);
        $s3 = (int) round(($sourceWords[3] / $denom) * 100);

        if ($s1 > 0) {
            $primarySources[] = [
                'id' => 1,
                'name' => 'Neural RoBERTa High-Confidence AI (TMR + ChatGPT-RoBERTa)',
                'type' => 'SlopTotal Neural Ensemble',
                'color' => '#dc2626',
                'percentage' => $s1,
            ];
        }
        if ($s2 > 0) {
            $primarySources[] = [
                'id' => 2,
                'name' => 'Neural Moderate / Mixed AI Signals',
                'type' => 'SlopTotal Neural Ensemble',
                'color' => '#c026d3',
                'percentage' => $s2,
            ];
        }
        if ($s3 > 0) {
            $primarySources[] = [
                'id' => 3,
                'name' => 'Pola Stilometri & AI-Humanizer (ID/EN)',
                'type' => 'Stylometric & Anti-Humanizer Calibrator',
                'color' => '#7c3aed',
                'percentage' => $s3,
            ];
        }
        usort($primarySources, fn ($a, $b) => $b['percentage'] <=> $a['percentage']);

        return [
            'model' => $workerData['model'] ?? self::MODEL_NAME,
            'word_count' => $totalWords,
            'score' => $overallScore,
            'tmr_avg' => $tmrAvg,
            'roberta_avg' => $robAvg,
            'stylo_avg' => $styloAvg,
            'primary_sources' => $primarySources,
            'paragraphs' => $paragraphs,
        ];
    }

    private function scoreStylometryAndHumanizer(string $para): array
    {
        $lower = mb_strtolower($para, 'UTF-8');
        $score = 5;
        $notes = [];

        $clicheHits = 0;
        foreach (self::AI_CLICHES as $c) {
            if (str_contains($lower, $c)) {
                $clicheHits++;
            }
        }
        if ($clicheHits > 0) {
            $score += min(55, $clicheHits * 16);
            $notes[] = "{$clicheHits} frasa klise AI";
        }

        $humHits = 0;
        foreach (self::HUMANIZER_TELLS as $h) {
            if (str_contains($lower, $h)) {
                $humHits++;
            }
        }
        if ($humHits > 0) {
            $score += min(45, $humHits * 22);
            $notes[] = "{$humHits} pola AI-Humanizer";
        }

        if (preg_match('/\?\s+[A-Z][^?.!]{3,40}\./', $para)) {
            $score += 18;
            $notes[] = 'pertanyaan retoris pendek';
        }

        return [
            'score' => min(95, $score),
            'notes' => $notes ?: ['pola linguistik'],
        ];
    }

    private function callNeuralWorker(array $paragraphs): array
    {
        $workerUrl = rtrim((string) env('ROBERTA_WORKER_URL', 'http://127.0.0.1:8011'), '/');

        try {
            $resp = Http::timeout(240)->post($workerUrl . '/detect', [
                'paragraphs' => $paragraphs,
            ]);
            if ($resp->successful() && is_array($resp->json('results'))) {
                return $resp->json();
            }
        } catch (\Throwable $e) {
            // Fall back to direct CLI call
        }

        $script = base_path('roberta-worker/detect.mjs');
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open(['node', $script], $descriptors, $pipes, base_path('roberta-worker'));
        if (!is_resource($proc)) {
            throw new \RuntimeException('Gagal menjalankan Neural Ensemble worker.');
        }

        fwrite($pipes[0], json_encode(['paragraphs' => $paragraphs]));
        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        if ($code !== 0) {
            throw new \RuntimeException('Neural worker error: ' . trim($stderr));
        }

        return json_decode($stdout ?: '{}', true) ?: ['results' => []];
    }

    private function emptyResult(): array
    {
        return [
            'model' => self::MODEL_NAME,
            'word_count' => 0,
            'score' => 0,
            'tmr_avg' => 0,
            'roberta_avg' => 0,
            'stylo_avg' => 0,
            'primary_sources' => [],
            'paragraphs' => [],
        ];
    }
}
