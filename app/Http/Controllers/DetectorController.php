<?php

namespace App\Http\Controllers;

use App\Models\ScanReport;
use App\Services\AcademicAiDetectorService;
use App\Services\DocumentExtractorService;
use App\Services\GeminiForensicService;
use App\Services\ImageAiDetectorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DetectorController extends Controller
{
    public function index(Request $request)
    {
        // Select ONLY lightweight columns — NEVER fetch pdf_base64 / paragraphs_result / image previews on dashboard
        $history = ScanReport::select([
            'id',
            'uuid',
            'type',
            'title',
            'filename',
            'overall_ai_score',
            'created_at',
        ])->latest()->limit(15)->get();
        $cfg = $this->getGeminiConfig($request);

        return view('detector.index', [
            'history' => $history,
            'geminiActive' => $cfg['api_key'] !== '',
            'geminiModel' => $cfg['model'],
        ]);
    }

    public function saveGeminiKey(Request $request)
    {
        $validated = $request->validate([
            'gemini_api_key' => 'nullable|string|max:255',
            'gemini_model' => 'nullable|string|max:80',
        ]);

        $key = trim((string) ($validated['gemini_api_key'] ?? ''));
        $model = trim((string) ($validated['gemini_model'] ?? GeminiForensicService::DEFAULT_MODEL));
        if ($model === '' || in_array($model, ['gemini-2.5-flash', 'gemini-2.0-flash', 'gemini-1.5-flash'], true)) {
            $model = GeminiForensicService::DEFAULT_MODEL;
        }

        // Persist across ALL browsers and restarts in private local storage
        Storage::disk('local')->put('gemini_config.json', json_encode([
            'api_key' => $key,
            'model' => $model,
        ], JSON_PRETTY_PRINT));

        $request->session()->put('gemini_api_key', $key);
        $request->session()->put('gemini_model', $model);

        return redirect()->route('detector.index')->with('success', 'Pengaturan Gemini API (Lapisan 2 Forensik) berhasil disimpan permanen untuk semua browser.');
    }

    public function scanText(
        Request $request,
        DocumentExtractorService $extractor,
        AcademicAiDetectorService $academicDetector,
        GeminiForensicService $geminiForensic
    ) {
        @set_time_limit(300);

        $request->validate([
            'title' => 'nullable|string|max:200',
            'text' => 'nullable|string',
            'document' => 'nullable|file|mimes:pdf,docx,txt,md|max:15360',
            'excluded_pages' => 'nullable|string|max:255',
        ]);

        $text = trim((string) $request->input('text', ''));
        $filename = null;
        $pdfPath = null;
        $pdfBase64 = null;
        $reportUuid = (string) Str::uuid();
        $excludedSpec = trim((string) $request->input('excluded_pages', ''));
        $excludedPages = $extractor->parseExcludedPages($excludedSpec);
        $extractMeta = [
            'total_pages' => 0,
            'excluded_pages' => [],
            'included_pages' => [],
            'excluded_ranges' => '',
            'included_ranges' => '',
        ];

        if ($request->hasFile('document')) {
            $file = $request->file('document');
            $filename = $file->getClientOriginalName();
            $extractMeta = $extractor->extractWithMeta($file, $excludedPages);
            $text = $extractMeta['text'];

            if (strtolower($file->getClientOriginalExtension()) === 'pdf') {
                // Store base64 in DB for Vercel serverless persistence (up to 4.5MB)
                if (($file->getSize() ?: 0) <= 4718592) {
                    $pdfBase64 = base64_encode(file_get_contents($file->getRealPath()) ?: '');
                }
                try {
                    $pdfPath = $file->storeAs('uploads', $reportUuid . '.pdf', 'local');
                } catch (\Throwable $e) {
                    $pdfPath = 'db:' . $reportUuid . '.pdf';
                }
            }
        }

        if (mb_strlen($text) < 30) {
            return back()->withInput()->withErrors([
                'text' => 'Tidak ada teks cukup untuk dianalisis (minimal 30 karakter). Periksa kembali file atau daftar halaman yang dikecualikan.',
            ]);
        }

        // Layer 1: Academic AI Detector (Stylometry + ID/EN Cliché + Anti-Humanizer)
        // Computed strictly on included pages only (excluded pages already removed by extractor)
        $layer1 = $academicDetector->analyze($text);

        // Deterministic content hash of included text + excluded page scope for cross-instance consistency
        $docContentHash = hash('sha256', $text . '|' . ($extractMeta['excluded_ranges'] ?? ''));

        // Check existing DB reports (read-only, lightweight metadata only) for an identical word_v5 scan
        $cachedReport = null;
        try {
            $recentMatches = ScanReport::where('type', 'text')
                ->where('word_count', $layer1['word_count'])
                ->latest('id')
                ->limit(40)
                ->get(['id', 'engines_result']);

            $matchedId = null;
            foreach ($recentMatches as $candidate) {
                $meta = $candidate->engines_result[0] ?? null;
                if (
                    is_array($meta)
                    && ($meta['calc_version'] ?? '') === 'word_v6'
                    && ($meta['content_hash'] ?? '') === $docContentHash
                ) {
                    $matchedId = $candidate->id;
                    break;
                }
            }

            if ($matchedId !== null) {
                $found = ScanReport::select(['id', 'engines_result', 'paragraphs_result'])->find($matchedId);
                if ($found && is_array($found->paragraphs_result)) {
                    $cachedReport = $found;
                }
            }
        } catch (\Throwable $e) {
            $cachedReport = null;
        }

        // Layer 2: Gemini Qualitative Forensic Audit (ONLY on included pages, never excluded pages)
        $geminiCfg = $this->getGeminiConfig($request);
        $geminiKey = $geminiCfg['api_key'];
        $geminiModel = $geminiCfg['model'];

        $paragraphs = $layer1['paragraphs'];
        $forensicSummary = null;
        $layer2Status = 'unconfigured';
        $usedGeminiModel = $geminiModel;

        // Normalize Layer 1 paragraphs into Full AI (1) vs AI Humanizer (2)
        foreach ($paragraphs as &$p) {
            if (($p['level'] ?? 'none') !== 'none') {
                $p['source_id'] = (($p['source_id'] ?? 1) === 2) ? 2 : 1;
            }
        }
        unset($p);

        if ($cachedReport) {
            $paragraphs = $cachedReport->paragraphs_result;
            $cachedMeta = $cachedReport->engines_result[0] ?? [];
            $forensicSummary = $cachedMeta['note'] ?? null;
            $layer2Status = $cachedMeta['gemini_status'] ?? 'live';
            $usedGeminiModel = $cachedMeta['gemini_model'] ?? $geminiModel;
        } else {
            $layer2 = $geminiForensic->analyze($paragraphs, $geminiKey, $geminiModel, $extractMeta);
            $layer2Status = $layer2['status'] ?? 'unconfigured';
            $usedGeminiModel = $layer2['model'] ?? $geminiModel;

            if ($layer2Status === 'live') {
                $forensicSummary = $layer2['summary'] ?? null;

                $geminiMap = [];
                foreach (($layer2['flagged_paragraphs'] ?? []) as $fp) {
                    if (isset($fp['index'])) {
                        $geminiMap[(int) $fp['index']] = $fp;
                    }
                }

                foreach ($paragraphs as &$p) {
                    if (($p['word_count'] ?? 0) < 15) {
                        continue;
                    }
                    $g = $geminiMap[$p['index']] ?? null;
                    if ($g) {
                        $gScore = max(0, min(98, (int) ($g['score'] ?? 70)));
                        $p['risk_score'] = max($p['risk_score'], $gScore);
                        $p['level'] = ($g['level'] ?? 'high') === 'high' || $p['risk_score'] >= 55 ? 'high' : 'med';
                        $p['source_id'] = (($g['category'] ?? 'ai_humanized') === 'ai_pure') ? 1 : 2;
                        if (!empty($g['reason'])) {
                            array_unshift($p['reasons'], 'Gemini Forensik: ' . $g['reason']);
                        }
                    }
                }
                unset($p);
            } else {
                $forensicSummary = $layer2['note'] ?? null;
            }
        }

        // EXACT PER-WORD PERCENTAGE CALCULATION across ALL words of the included pages:
        // - Excluded pages are already omitted before extraction (0 words in $paragraphs, NOT counted as Non-AI)
        // - Full AI (%) = round(fullAiWords / totalWords * 100)
        // - AI Humanizer (%) = round(humanizerWords / totalWords * 100)
        // - AI Detection Index (%) = Full AI (%) + AI Humanizer (%)
        // - Non-AI (%) = 100 - AI Detection Index (%)
        $totalWords = 0;
        $fullAiWords = 0;
        $humanizerWords = 0;

        foreach ($paragraphs as $p) {
            $wc = max(0, (int) ($p['word_count'] ?? 0));
            $totalWords += $wc;
            if (($p['level'] ?? 'none') !== 'none') {
                if ((int) ($p['source_id'] ?? 1) === 2) {
                    $humanizerWords += $wc;
                } else {
                    $fullAiWords += $wc;
                }
            }
        }

        $denomWords = max(1, $totalWords);
        $fullAiPct = (int) round(($fullAiWords / $denomWords) * 100);
        $humanizerPct = (int) round(($humanizerWords / $denomWords) * 100);

        // Guard against rounding sum > 100%
        if (($fullAiPct + $humanizerPct) > 100) {
            if ($fullAiPct >= $humanizerPct) {
                $fullAiPct = 100 - $humanizerPct;
            } else {
                $humanizerPct = 100 - $fullAiPct;
            }
        }

        $overallScore = $fullAiPct + $humanizerPct;
        $humanCleanPct = max(0, 100 - $overallScore);

        $primarySources = [];
        if ($fullAiPct > 0) {
            $primarySources[] = [
                'id' => 1,
                'name' => 'Full AI (Tulisan AI Murni)',
                'type' => 'Merah • AI Detection',
                'color' => '#dc2626',
                'percentage' => $fullAiPct,
            ];
        }
        if ($humanizerPct > 0) {
            $primarySources[] = [
                'id' => 2,
                'name' => 'AI Humanizer (Parafrase / Anti-Detektor AI)',
                'type' => 'Orange • AI Humanizer Detection',
                'color' => '#ea580c',
                'percentage' => $humanizerPct,
            ];
        }
        usort($primarySources, fn ($a, $b) => $b['percentage'] <=> $a['percentage']);

        $clichePct = $fullAiPct;
        $styloPct = $humanCleanPct;

        $title = trim((string) $request->input('title', ''));
        if ($title === '') {
            $title = $filename ?: 'Analisis Teks — ' . now()->format('d M Y H:i');
        }

        $report = ScanReport::create([
            'uuid' => $reportUuid,
            'type' => 'text',
            'title' => $title,
            'filename' => $filename ?: 'Teks Langsung.txt',
            'pdf_path' => $pdfPath,
            'pdf_base64' => $pdfBase64,
            'excluded_pages' => !empty($extractMeta['excluded_pages'])
                ? implode(',', $extractMeta['excluded_pages'])
                : ($excludedSpec !== '' ? implode(',', $excludedPages) : null),
            'word_count' => $layer1['word_count'],
            'overall_ai_score' => $overallScore,
            'ai_pure_score' => $clichePct,
            'ai_humanized_score' => $humanizerPct,
            'external_api_score' => $styloPct,
            'engines_result' => [
                [
                    'engine' => 'academic-ai-detector',
                    'slug' => 'academic-ai-detector',
                    'mode' => $layer2Status === 'live' ? 'Layer 1 + Layer 2 Gemini' : 'Layer 1 Lokal',
                    'status' => $layer2Status === 'live' ? 'live' : 'active',
                    'score' => $overallScore,
                    'note' => $forensicSummary ?: 'Ensemble 4-Lapis (SlopTotal + Lynote + Anti-Humanizer + Gemini 3.5) aktif.',
                    'calc_version' => 'word_v6',
                    'content_hash' => $docContentHash,
                    'total_words' => $totalWords,
                    'full_ai_words' => $fullAiWords,
                    'humanizer_words' => $humanizerWords,
                    'total_pages' => $extractMeta['total_pages'],
                    'excluded_pages_list' => $extractMeta['excluded_pages'],
                    'included_pages_count' => count($extractMeta['included_pages']),
                    'excluded_pages_count' => count($extractMeta['excluded_pages']),
                    'included_pages_ranges' => $extractMeta['included_ranges'] ?? '',
                    'excluded_pages_ranges' => $extractMeta['excluded_ranges'] ?? '',
                    'gemini_status' => $layer2Status,
                    'gemini_model' => $usedGeminiModel,
                ],
            ],
            'primary_sources' => $primarySources,
            'paragraphs_result' => $paragraphs,
        ]);

        return redirect()->route('detector.report', $report->uuid);
    }

    public function scanImage(
        Request $request,
        ImageAiDetectorService $imageDetector
    ) {
        $request->validate([
            'title' => 'nullable|string|max:200',
            'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:10240',
            'ela_score' => 'nullable|numeric|min:0|max:100',
            'noise_uniformity' => 'nullable|numeric|min:0|max:100',
            'ela_preview' => 'nullable|string',
        ]);

        $file = $request->file('image');
        $filename = $file->getClientOriginalName();

        $forensics = $imageDetector->analyze($file, [
            'ela_score' => $request->input('ela_score'),
            'noise_uniformity' => $request->input('noise_uniformity'),
        ]);

        $mime = $file->getMimeType() ?: 'image/jpeg';
        $imgPreview = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($file->getRealPath()));
        $elaPreview = $request->input('ela_preview');
        if ($elaPreview && !str_starts_with($elaPreview, 'data:image/')) {
            $elaPreview = null;
        }

        $title = trim((string) $request->input('title', '')) ?: $filename;

        $report = ScanReport::create([
            'uuid' => (string) Str::uuid(),
            'type' => 'image',
            'title' => $title,
            'filename' => $filename,
            'word_count' => 0,
            'overall_ai_score' => $forensics['overall_ai_score'],
            'ai_pure_score' => $forensics['metadata_score'],
            'ai_humanized_score' => $forensics['visual_score'],
            'external_api_score' => null,
            'engines_result' => [],
            'primary_sources' => $forensics['primary_sources'],
            'image_forensics' => $forensics,
            'image_preview' => $imgPreview,
            'ela_preview' => $elaPreview,
        ]);

        return redirect()->route('detector.report', $report->uuid);
    }

    public function report(string $uuid)
    {
        // Exclude pdf_base64 so opening a report page never downloads multi-MB base64 blobs from Supabase
        $report = ScanReport::select([
            'id',
            'uuid',
            'type',
            'title',
            'filename',
            'pdf_path',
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
            'created_at',
            'updated_at',
        ])->where('uuid', $uuid)->firstOrFail();

        return view('detector.report', ['report' => $report]);
    }

    public function streamPdf(string $uuid)
    {
        $report = ScanReport::select(['id', 'uuid', 'filename', 'pdf_path', 'pdf_base64'])
            ->where('uuid', $uuid)
            ->firstOrFail();
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $report->filename ?: 'dokumen.pdf');

        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $safeName . '"',
            'Cache-Control' => 'public, max-age=604800, immutable',
        ];

        if ($report->pdf_path && !str_starts_with($report->pdf_path, 'db:') && Storage::disk('local')->exists($report->pdf_path)) {
            $fullPath = Storage::disk('local')->path($report->pdf_path);
            return response()->file($fullPath, $headers);
        }

        if (!empty($report->pdf_base64)) {
            $binary = base64_decode($report->pdf_base64, true);
            if ($binary !== false) {
                return response($binary, 200, $headers);
            }
        }

        abort(404, 'File PDF asli tidak ditemukan untuk laporan ini.');
    }

    public function destroy(string $uuid)
    {
        $report = ScanReport::select(['id', 'uuid', 'pdf_path'])->where('uuid', $uuid)->first();
        if ($report) {
            if ($report->pdf_path && Storage::disk('local')->exists($report->pdf_path)) {
                Storage::disk('local')->delete($report->pdf_path);
            }
            $report->delete();
        }
        return redirect()->route('detector.index')->with('success', 'Riwayat laporan dihapus.');
    }

    private function getGeminiConfig(Request $request): array
    {
        $defaultModel = env('GEMINI_MODEL', GeminiForensicService::DEFAULT_MODEL);

        if (Storage::disk('local')->exists('gemini_config.json')) {
            $data = json_decode(Storage::disk('local')->get('gemini_config.json'), true);
            if (is_array($data) && !empty($data['api_key'])) {
                return [
                    'api_key' => trim((string) $data['api_key']),
                    'model' => trim((string) ($data['model'] ?: $defaultModel)),
                ];
            }
        }

        $sess = trim((string) $request->session()->get('gemini_api_key', ''));
        if ($sess !== '') {
            return [
                'api_key' => $sess,
                'model' => trim((string) $request->session()->get('gemini_model', $defaultModel)),
            ];
        }

        return [
            'api_key' => trim((string) env('GEMINI_API_KEY', '')),
            'model' => $defaultModel,
        ];
    }
}
