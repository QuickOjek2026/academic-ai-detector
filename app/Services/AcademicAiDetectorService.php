<?php

namespace App\Services;

/**
 * Academic AI Detector Service (Skripsi & Laporan Akhir — ID & EN)
 *
 * Direct PHP implementation of the `academic-ai-detector` Antigravity skill:
 * - Quantitative stylometry from `scripts/analyze_text.mjs` (burstiness CV,
 *   Indonesian & English AI clichés, buzzword density, mechanical starters,
 *   symmetrical rhetoric, boldface listicle patterns)
 * - Qualitative academic forensics from `references/indicators-id-en.md`
 *   (translationese, AI-humanizer signals, zero-cliché anomaly, non-narrative
 *   filtering, and false-positive guardrails for empirical field data)
 */
class AcademicAiDetectorService
{
    public const ENGINE_NAME = 'Academic AI Detector (Skripsi & Laporan Akhir — ID/EN)';

    private const AI_PHRASES_ID = [
        'dalam era digital', 'di era digital', 'era globalisasi yang terus berkembang',
        'seiring dengan perkembangan', 'perkembangan teknologi yang semakin pesat',
        'tidak dapat dipungkiri bahwa', 'tak dapat dipungkiri bahwa',
        'memainkan peran penting', 'memainkan peran yang sangat penting', 'memainkan peran krusial',
        'memainkan peran sentral', 'berperan penting dalam', 'hal ini menunjukkan bahwa',
        'dapat disimpulkan bahwa secara keseluruhan', 'secara keseluruhan dapat disimpulkan',
        'dalam konteks ini', 'penting untuk memahami bahwa', 'penting untuk dicatat bahwa',
        'perlu dicatat bahwa', 'menavigasi tantangan', 'menyoroti pentingnya',
        'menggali lebih dalam', 'membuka potensi', 'wawasan berharga', 'mendorong inovasi',
        'lanskap digital', 'lanskap bisnis', 'secara komprehensif', 'secara holistik',
        'secara signifikan', 'secara optimal', 'efektif dan efisien',
        'oleh karena itu penting untuk', 'dengan demikian dapat dikatakan',
        'diharapkan penelitian selanjutnya dapat',
    ];

    private const AI_PHRASES_EN = [
        "in today's rapidly evolving", 'in the ever-evolving', 'it is worth noting that',
        'it is important to note that', 'delve into', 'delving into', 'plays a pivotal role',
        'plays a crucial role', 'underscores the importance', 'highlights the importance',
        'sheds light on', 'serves as a testament', 'a myriad of', 'in conclusion, it is evident',
        'navigate the complexities', 'navigating the challenges', 'foster innovation',
        'unlock the potential', 'valuable insights', 'holistic approach',
        'comprehensive overview', 'multifaceted nature', 'ever-changing landscape',
    ];

    private const TRANSLATIONESE = [
        'menavigasi tantangan', 'lanskap digital', 'lanskap bisnis', 'lanskap industri',
        'menyoroti pentingnya', 'menggarisbawahi pentingnya', 'menggali lebih dalam',
        'membuka potensi', 'memainkan peran sentral', 'memainkan peran krusial',
        'wawasan berharga', 'mendorong inovasi', 'sebagai permadani',
    ];

    private const HUMANIZER_MARKERS = [
        'bagi saya,', 'menurut saya,', 'di atas kertas', 'bagus? jelas bagus',
        'buat apa meneliti', 'kalau anda berniat', 'anda bisa membuat',
        'bikin bingung', 'bikin kaget', 'belum kelar', 'prinsipnya sederhana:',
        'rasanya jauh lebih hidup', 'bukan jaminan laba', 'belum tentu tanda',
        'bukan urusan teknis semata', 'pada praktiknya,',
    ];

    private const BUZZWORDS = [
        'komprehensif', 'holistik', 'krusial', 'esensial', 'signifikan', 'optimal',
        'menyeluruh', 'dinamis', 'inovatif', 'transformatif', 'berkelanjutan', 'multifaset',
        'strategis', 'fundamental', 'lanskap', 'sinergi', 'paradigma', 'implementasi',
        'integrasi', 'ekosistem',
        'comprehensive', 'holistic', 'crucial', 'essential', 'significant', 'optimal',
        'dynamic', 'innovative', 'transformative', 'sustainable', 'multifaceted', 'strategic',
        'pivotal', 'paramount', 'nuanced', 'tapestry', 'realm', 'landscape', 'underscore',
        'leverage', 'streamline', 'robust', 'seamless', 'foster', 'delve',
    ];

    private const MECHANICAL_STARTERS = [
        '/^selain itu[, ]/i', '/^lebih lanjut[, ]/i', '/^di sisi lain[, ]/i',
        '/^oleh karena itu[, ]/i', '/^dengan demikian[, ]/i', '/^namun demikian[, ]/i',
        '/^sementara itu[, ]/i', '/^sebagai tambahan[, ]/i', '/^secara keseluruhan[, ]/i',
        '/^pada akhirnya[, ]/i',
        '/^furthermore[, ]/i', '/^moreover[, ]/i', '/^additionally[, ]/i',
        '/^in addition[, ]/i', '/^on the other hand[, ]/i', '/^consequently[, ]/i',
        '/^therefore[, ]/i', '/^nevertheless[, ]/i', '/^in conclusion[, ]/i', '/^overall[, ]/i',
    ];

    // Layer 1A (sloptotal): High-frequency structural n-grams common in Indonesian LLM academic writing
    private const AI_STRUCTURAL_NGRAMS_ID = [
        'merupakan salah satu', 'digunakan untuk', 'bertujuan untuk', 'sehingga dapat',
        'berdasarkan hasil analisis', 'dalam menjalankan', 'sesuai dengan', 'secara bertahap',
        'secara menyeluruh', 'secara berkelanjutan', 'secara efektif', 'secara terarah',
        'dapat disimpulkan bahwa', 'dapat digunakan untuk', 'dapat membantu', 'memiliki peran',
        'berperan dalam', 'diharapkan dapat', 'melalui pendekatan', 'melalui pengembangan',
        'sebagai dasar dalam', 'sebagai bentuk', 'dalam situasi seperti itu', 'dalam rangka',
        'mengidentifikasi kekuatan', 'efisiensi operasional', 'pengambilan keputusan',
        'keunggulan kompetitif', 'sumber daya manusia', 'kegiatan operasional',
    ];

    public function analyze(string $text): array
    {
        $words = $this->tokenizeWords($text);
        $totalWords = count($words);
        $splitParagraphs = preg_split('/\r?\n\s*\r?\n+/', trim($text)) ?: [];
        $rawParagraphs = $this->mergeConsecutiveTableBlocks($splitParagraphs);

        $lowerDoc = mb_strtolower($text, 'UTF-8');
        $docClicheHits = $this->countPhraseHits($lowerDoc, self::AI_PHRASES_ID)
            + $this->countPhraseHits($lowerDoc, self::AI_PHRASES_EN);
        $docHumanizerHits = $this->countPhraseHits($lowerDoc, self::HUMANIZER_MARKERS);

        // Zero-cliché humanizer anomaly on long academic docs (> 450 words)
        $zeroClicheAnomaly = ($totalWords >= 450 && $docClicheHits === 0 && $docHumanizerHits >= 2);

        $sourceCounts = [
            1 => ['id' => 1, 'name' => 'Frasa Klise AI & Translationese (ID/EN)', 'type' => 'academic-ai-detector • Lexical & Cliché', 'color' => '#dc2626', 'words' => 0],
            2 => ['id' => 2, 'name' => 'Pola AI-Humanizer & Opini Artifisial', 'type' => 'academic-ai-detector • Anti-Humanizer', 'color' => '#c026d3', 'words' => 0],
            3 => ['id' => 3, 'name' => 'Burstiness Rendah (Panjang Kalimat Seragam)', 'type' => 'academic-ai-detector • Stylometry CV', 'color' => '#7c3aed', 'words' => 0],
            4 => ['id' => 4, 'name' => 'Transisi Mekanis & Simetri Retoris', 'type' => 'academic-ai-detector • Structural Pattern', 'color' => '#0d9488', 'words' => 0],
            5 => ['id' => 5, 'name' => 'Kepadatan Buzzword Abstrak Akademik', 'type' => 'academic-ai-detector • Buzzword Density', 'color' => '#16a34a', 'words' => 0],
        ];

        $paragraphs = [];
        $analyzedWords = 0;
        $stylometryWords = 0;
        $humanizerWords = 0;
        $clicheWords = 0;
        $weightedScoreSum = 0.0;

        foreach ($rawParagraphs as $idx => $rawPara) {
            $para = trim(preg_replace('/\s+/u', ' ', $rawPara));
            if ($para === '') {
                continue;
            }

            $pWords = $this->tokenizeWords($para);
            $wCount = count($pWords);

            // Filter non-narrative parts (headings, TOC dotted lines, reference lists, short table rows)
            if ($wCount < 22 || $this->isNonNarrative($para)) {
                $paragraphs[] = [
                    'index' => $idx + 1,
                    'text' => $para,
                    'word_count' => $wCount,
                    'risk_score' => 0,
                    'level' => 'none',
                    'source_id' => null,
                    'reasons' => [],
                ];
                continue;
            }

            $lower = mb_strtolower($para, 'UTF-8');
            $sentences = $this->splitSentences($para);
            $sentLens = array_map(fn ($s) => count($this->tokenizeWords($s)), $sentences);
            $cv = $this->coefficientOfVariation($sentLens);

            $score = 10;
            $reasons = [];
            $weights = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];

            // 1. Burstiness (CV)
            if (count($sentences) >= 3) {
                if ($cv < 0.22) {
                    $score += 24;
                    $weights[3] += 24;
                    $reasons[] = 'Panjang kalimat sangat seragam (CV=' . number_format($cv, 2) . ')';
                } elseif ($cv < 0.32) {
                    $score += 14;
                    $weights[3] += 14;
                    $reasons[] = 'Variasi panjang kalimat rendah (CV=' . number_format($cv, 2) . ')';
                }
            }

            // 2. AI Cliché Phrases + Translationese
            $matchedPhrases = $this->findMatchedPhrases($lower, array_merge(self::AI_PHRASES_ID, self::AI_PHRASES_EN));
            $matchedTrans = $this->findMatchedPhrases($lower, self::TRANSLATIONESE);
            if (count($matchedPhrases) > 0) {
                $pts = min(38, count($matchedPhrases) * 12 + count($matchedTrans) * 6);
                $score += $pts;
                $weights[1] += $pts;
                $reasons[] = 'Frasa klise AI (' . count($matchedPhrases) . 'x): "' . implode('", "', array_slice($matchedPhrases, 0, 3)) . '"';
            }

            // 3. Buzzword Density
            $buzzHits = 0;
            foreach ($pWords as $w) {
                if (in_array($w, self::BUZZWORDS, true)) {
                    $buzzHits++;
                }
            }
            $buzzRate = ($buzzHits / max(1, $wCount)) * 100;
            if ($buzzRate >= 4.0) {
                $score += 22;
                $weights[5] += 22;
                $reasons[] = 'Kepadatan buzzword tinggi (' . number_format($buzzRate, 1) . '%)';
            } elseif ($buzzRate >= 2.2) {
                $score += 12;
                $weights[5] += 12;
                $reasons[] = 'Kepadatan buzzword cukup tinggi (' . number_format($buzzRate, 1) . '%)';
            }

            // 4. Mechanical starters & symmetrical rhetoric
            $hasStarter = false;
            foreach (self::MECHANICAL_STARTERS as $rx) {
                if (preg_match($rx, $para)) {
                    $hasStarter = true;
                    break;
                }
            }
            $hasNotOnly = (str_contains($lower, 'tidak hanya') && str_contains($lower, 'tetapi juga'))
                || (str_contains($lower, 'bukan hanya') && str_contains($lower, 'melainkan juga'))
                || (str_contains($lower, 'bukan sekadar') && str_contains($lower, 'melainkan'))
                || (str_contains($lower, 'not only') && str_contains($lower, 'but also'));
            $hasBoldList = (bool) preg_match('/\*\*[^*]{3,60}:\*\*/', $para);

            if ($hasStarter) {
                $score += 12;
                $weights[4] += 12;
                $reasons[] = 'Diawali konektor transisi mekanis';
            }
            if ($hasNotOnly) {
                $score += 12;
                $weights[4] += 12;
                $reasons[] = 'Pola retoris simetris ("tidak hanya ... tetapi juga")';
            }
            if ($hasBoldList) {
                $score += 12;
                $weights[4] += 12;
                $reasons[] = 'Pola listicle **Judul:** Penjelasan';
            }

            // 5. AI-Humanizer Forensics (ksanyok/TextHumanize reverse fingerprints + indicators-id-en.md)
            $matchedHum = $this->findMatchedPhrases($lower, self::HUMANIZER_MARKERS);
            $hasRhetQ = (bool) preg_match('/\?\s+[A-Z][^?.!]{3,40}\./', $para);
            $hasSemiChain = substr_count($para, ';') >= 2;
            if (count($matchedHum) > 0 || $hasRhetQ) {
                $pts = min(44, count($matchedHum) * 20 + ($hasRhetQ ? 16 : 0));
                $score += $pts;
                $weights[2] += $pts;
                if (count($matchedHum) > 0) {
                    $reasons[] = 'Indikasi AI-Humanizer: "' . implode('", "', array_slice($matchedHum, 0, 2)) . '"';
                }
                if ($hasRhetQ) {
                    $reasons[] = 'Pertanyaan retoris pendek khas AI-Humanizer';
                }
            }
            if ($zeroClicheAnomaly && $hasSemiChain) {
                $score += 18;
                $weights[2] += 18;
                $reasons[] = 'Anomali zero-cliché + rantai titik-koma simetris';
            }

            // 6. Layer 1A (pablocaeg/sloptotal): Compression ratio, MATTR lexical diversity, structural n-grams
            $matchedNgrams = $this->findMatchedPhrases($lower, self::AI_STRUCTURAL_NGRAMS_ID);
            if (count($matchedNgrams) >= 3) {
                $pts = min(28, count($matchedNgrams) * 7);
                $score += $pts;
                $weights[1] += $pts;
                $reasons[] = 'Pola n-gram struktural AI (' . count($matchedNgrams) . 'x): "' . implode('", "', array_slice($matchedNgrams, 0, 2)) . '"';
            } elseif (count($matchedNgrams) === 2 && $wCount <= 70) {
                $score += 12;
                $weights[1] += 12;
                $reasons[] = 'Kepadatan n-gram struktural AI: "' . implode('", "', $matchedNgrams) . '"';
            }

            if ($wCount >= 45 && function_exists('gzcompress')) {
                $compRatio = $this->compressionRatio($lower);
                if ($compRatio < 0.46) {
                    $score += 18;
                    $weights[3] += 18;
                    $reasons[] = 'Redundansi kompresi tinggi / repetitif (ratio=' . number_format($compRatio, 2) . ')';
                } elseif ($compRatio < 0.52 && $wCount >= 70) {
                    $score += 10;
                    $weights[3] += 10;
                }
            }

            $mattr = $this->movingAverageTtr($pWords, 40);
            if ($wCount >= 40 && $mattr < 0.64) {
                $score += 14;
                $weights[3] += 14;
                $reasons[] = 'Keragaman kosakata rendah (MATTR=' . number_format($mattr, 2) . ')';
            }

            // 7. Layer 1B (lynote-ai/ai-text-detector): Parallel list morphology & sentence-starter symmetry
            if ($this->hasParallelVerbList($para)) {
                $score += 22;
                $weights[4] += 22;
                $reasons[] = 'Struktur daftar paralel simetris khas AI (awalan kata kerja seragam)';
            }

            if ($this->hasRepetitiveSentenceStarters($sentences)) {
                $score += 14;
                $weights[4] += 14;
                $reasons[] = 'Pengulangan pola pembuka kalimat seragam antar-kalimat';
            }

            // 7B. AI-Generated Conceptual Table Block Detection (BMC, SWOT, Strategy Matrices)
            $tableSignal = $this->detectAiTableSymmetry($rawPara);
            if ($tableSignal['points'] > 0) {
                $score += $tableSignal['points'];
                $weights[4] += $tableSignal['points'];
                $reasons[] = $tableSignal['reason'];
            }

            // 8. False-Positive Guardrail: empirical field observation with 0 AI clichés/humanizer tells
            if (
                count($matchedPhrases) === 0
                && count($matchedHum) === 0
                && count($matchedNgrams) < 2
                && $buzzRate < 1.5
                && preg_match('/\b(wawancara|observasi|responden|bapak|ibu|tanggal|di pt|di cv|di ud|di desa|di kelurahan|gudang)\b/i', $lower)
            ) {
                $score = max(5, $score - 16);
            }

            $score = max(0, min(98, (int) round($score)));
            $analyzedWords += $wCount;
            $weightedScoreSum += ($score * $wCount);

            $level = 'none';
            $dominantSource = null;
            if ($score >= 34) {
                $level = $score >= 54 ? 'high' : 'med';
                arsort($weights);
                $dominantSource = (int) array_key_first($weights);
                if ($weights[$dominantSource] === 0) {
                    $dominantSource = 3;
                }
                $sourceCounts[$dominantSource]['words'] += $wCount;

                if ($dominantSource === 2) {
                    $humanizerWords += $wCount;
                } elseif ($dominantSource === 1 || $dominantSource === 5) {
                    $clicheWords += $wCount;
                } else {
                    $stylometryWords += $wCount;
                }
            }

            $paragraphs[] = [
                'index' => $idx + 1,
                'text' => $para,
                'word_count' => $wCount,
                'risk_score' => $score,
                'level' => $level,
                'source_id' => $dominantSource,
                'reasons' => $reasons,
            ];
        }

        $denom = max(1, $analyzedWords);
        $styloPct = (int) round(($stylometryWords / $denom) * 100);
        $humPct = (int) round(($humanizerWords / $denom) * 100);
        $clichePct = (int) round(($clicheWords / $denom) * 100);

        $flaggedPct = min(98, $styloPct + $humPct + $clichePct);
        $avgScore = (int) round($weightedScoreSum / $denom);
        $overallScore = $analyzedWords > 0
            ? (int) min(98, max(0, round($flaggedPct * 0.65 + $avgScore * 0.35)))
            : 0;

        $primarySources = [];
        foreach ($sourceCounts as $src) {
            $pct = (int) round(($src['words'] / $denom) * 100);
            if ($pct > 0) {
                $primarySources[] = [
                    'id' => $src['id'],
                    'name' => $src['name'],
                    'type' => $src['type'],
                    'color' => $src['color'],
                    'percentage' => $pct,
                ];
            }
        }
        usort($primarySources, fn ($a, $b) => $b['percentage'] <=> $a['percentage']);

        return [
            'engine' => self::ENGINE_NAME,
            'word_count' => $totalWords,
            'score' => $overallScore,
            'cliche_pct' => $clichePct,
            'humanizer_pct' => $humPct,
            'stylometry_pct' => $styloPct,
            'primary_sources' => $primarySources,
            'paragraphs' => $paragraphs,
        ];
    }

    private function isNonNarrative(string $para): bool
    {
        // TOC dotted leaders (...... 12)
        if (substr_count($para, '....') >= 2) {
            return true;
        }
        // Bibliography / URL-heavy lines
        if (preg_match('/https?:\/\/\S+/', $para) && mb_strlen($para) < 260) {
            return true;
        }
        // Pure numeric / table lines (>35% digits)
        $digits = preg_match_all('/\d/', $para) ?: 0;
        if (mb_strlen($para) > 0 && ($digits / mb_strlen($para)) > 0.35) {
            return true;
        }
        return false;
    }

    private function countPhraseHits(string $lower, array $phrases): int
    {
        $total = 0;
        foreach ($phrases as $p) {
            $total += substr_count($lower, $p);
        }
        return $total;
    }

    private function findMatchedPhrases(string $lower, array $phrases): array
    {
        $found = [];
        foreach ($phrases as $p) {
            if (str_contains($lower, $p)) {
                $found[] = $p;
            }
        }
        return array_values(array_unique($found));
    }

    private function tokenizeWords(string $text): array
    {
        preg_match_all('/[a-zA-Z\x{00C0}-\x{024F}]+(?:[\'-][a-zA-Z\x{00C0}-\x{024F}]+)*/u', mb_strtolower($text, 'UTF-8'), $m);
        return $m[0] ?? [];
    }

    private function splitSentences(string $text): array
    {
        $protected = preg_replace('/\b(dr|drs|prof|ir|st|mt|sh|mh|se|mm|spd|mpd|dkk|dll|dsb|dst|hlm|no|vol|ed|et al|fig|mr|mrs|ms)\./i', '$1<DOT>', $text);
        $parts = preg_split('/(?<=[.!?])\s+/', $protected) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $s = trim(str_replace('<DOT>', '.', $p));
            if (count($this->tokenizeWords($s)) >= 3) {
                $out[] = $s;
            }
        }
        return $out;
    }

    private function coefficientOfVariation(array $values): float
    {
        $n = count($values);
        if ($n < 2) {
            return 0.5;
        }
        $mean = array_sum($values) / $n;
        if ($mean <= 0) {
            return 0.5;
        }
        $sumSq = 0.0;
        foreach ($values as $v) {
            $sumSq += ($v - $mean) ** 2;
        }
        return sqrt($sumSq / $n) / $mean;
    }

    private function compressionRatio(string $text): float
    {
        $rawLen = strlen($text);
        if ($rawLen === 0) {
            return 1.0;
        }
        $compressed = @gzcompress($text, 6);
        if ($compressed === false) {
            return 1.0;
        }
        return strlen($compressed) / $rawLen;
    }

    private function movingAverageTtr(array $words, int $window = 40): float
    {
        $n = count($words);
        if ($n === 0) {
            return 1.0;
        }
        if ($n <= $window) {
            return count(array_unique($words)) / $n;
        }
        $sum = 0.0;
        $steps = $n - $window + 1;
        for ($i = 0; $i < $steps; $i++) {
            $slice = array_slice($words, $i, $window);
            $sum += count(array_unique($slice)) / $window;
        }
        return $sum / $steps;
    }

    private function hasParallelVerbList(string $para): bool
    {
        // Detect 3+ numbered/bulleted items starting with identical Indonesian morphological prefixes (Me-/Pe-/Ber-)
        if (preg_match_all('/(?:^|\s)(?:\d+\.|[a-z]\.|[•\-])\s+([A-Z][a-z]{4,})/u', $para, $m) && count($m[1]) >= 3) {
            $prefixes = [];
            foreach ($m[1] as $word) {
                $lw = mb_strtolower($word, 'UTF-8');
                if (preg_match('/^(meng|meny|mem|men|me|peng|peny|pem|pen|ber|ter)/', $lw, $pm)) {
                    $root = substr($pm[1], 0, 2);
                    $prefixes[$root] = ($prefixes[$root] ?? 0) + 1;
                }
            }
            foreach ($prefixes as $cnt) {
                if ($cnt >= 3) {
                    return true;
                }
            }
        }
        return false;
    }

    private function hasRepetitiveSentenceStarters(array $sentences): bool
    {
        if (count($sentences) < 4) {
            return false;
        }
        $starters = [];
        foreach ($sentences as $s) {
            $w = $this->tokenizeWords($s);
            if (!empty($w)) {
                $first = $w[0];
                $starters[$first] = ($starters[$first] ?? 0) + 1;
            }
        }
        foreach ($starters as $cnt) {
            if ($cnt >= 3 && ($cnt / count($sentences)) >= 0.5) {
                return true;
            }
        }
        return false;
    }

    /**
     * Merge 3+ consecutive short non-numeric text rows (4-21 words each, e.g. BMC/SWOT table rows
     * extracted as separate blocks from PDF) into a single evaluable table block.
     */
    private function mergeConsecutiveTableBlocks(array $blocks): array
    {
        $result = [];
        $buffer = [];
        $bufferWords = 0;

        $flush = function () use (&$result, &$buffer, &$bufferWords) {
            if (empty($buffer)) {
                return;
            }
            if (count($buffer) >= 3 && $bufferWords >= 28) {
                $result[] = implode("\n", $buffer);
            } else {
                foreach ($buffer as $b) {
                    $result[] = $b;
                }
            }
            $buffer = [];
            $bufferWords = 0;
        };

        foreach ($blocks as $raw) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                continue;
            }
            $flat = trim(preg_replace('/\s+/u', ' ', $trimmed));
            $wc = count($this->tokenizeWords($flat));

            $isHeading = (bool) preg_match('/^(BAB\s+[IVX0-9]+|\d+\.\d+(?:\.\d+)?\s+[A-Z]|DAFTAR\s+|HALAMAN\s+|KATA\s+PENGANTAR)/u', $flat);
            $isShortTableRow = ($wc >= 4 && $wc <= 21) && !$isHeading && !$this->isNonNarrative($flat);

            if ($isShortTableRow) {
                $buffer[] = $trimmed;
                $bufferWords += $wc;
            } else {
                $flush();
                $result[] = $trimmed;
            }
        }
        $flush();

        return $result;
    }

    /**
     * Detect AI-generated conceptual tables (BMC, SWOT, strategy matrices):
     * 4+ rows with highly uniform row length AND repetitive comma-separated phrase cadence ("A, B, C, dan D.").
     */
    private function detectAiTableSymmetry(string $rawPara): array
    {
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\r?\n+/', $rawPara) ?: []),
            fn ($l) => $l !== '' && !$this->isNonNarrative($l)
        ));

        if (count($lines) < 4) {
            return ['points' => 0, 'reason' => ''];
        }

        $rowLengths = [];
        $commaListRows = 0;
        $shortClauseRows = 0;

        foreach ($lines as $line) {
            $wc = count($this->tokenizeWords($line));
            if ($wc < 4 || $wc > 28) {
                continue;
            }
            $rowLengths[] = $wc;
            $shortClauseRows++;
            if (substr_count($line, ',') >= 2) {
                $commaListRows++;
            }
        }

        if ($shortClauseRows < 4) {
            return ['points' => 0, 'reason' => ''];
        }

        $rowCv = $this->coefficientOfVariation($rowLengths);
        $commaRatio = $commaListRows / $shortClauseRows;

        if ($rowCv < 0.25 && $commaRatio >= 0.60) {
            return [
                'points' => 32,
                'reason' => 'Pola tabel teks simetris khas generate AI (' . $shortClauseRows . ' baris seragam, CV=' . number_format($rowCv, 2) . ', daftar koma berulang)',
            ];
        }

        if ($rowCv < 0.22 && $shortClauseRows >= 5 && $commaRatio >= 0.40) {
            return [
                'points' => 24,
                'reason' => 'Keseragaman struktur baris tabel teks khas AI (' . $shortClauseRows . ' baris, CV=' . number_format($rowCv, 2) . ')',
            ];
        }

        return ['points' => 0, 'reason' => ''];
    }
}
