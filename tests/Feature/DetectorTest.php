<?php

namespace Tests\Feature;

use App\Models\ScanReport;
use App\Services\DocumentExtractorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DetectorTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_academic_ai_detector_and_file_upload_card(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertSee('uploadedDocCard');
        $response->assertSee('Mulai Deteksi');
        $response->assertDontSee('Atur Gemini API');
        $response->assertDontSee('Lapisan 1: academic-ai-detector');
    }

    public function test_academic_ai_detector_flags_ai_text_and_highlights_yellow(): void
    {
        $aiText = "Dalam era digital yang terus berkembang pesat, pemanfaatan teknologi informasi memainkan peran yang sangat penting dalam meningkatkan efisiensi operasional perusahaan. Hal ini menunjukkan bahwa transformasi digital tidak hanya memberikan kemudahan akses data, tetapi juga mendorong inovasi secara komprehensif dan berkelanjutan di berbagai sektor industri.\n\nSelain itu, penerapan sistem informasi manajemen yang optimal dapat membantu organisasi dalam menavigasi tantangan di lanskap bisnis yang semakin dinamis. Secara keseluruhan, dapat disimpulkan bahwa integrasi teknologi yang efektif dan efisien merupakan faktor krusial yang memberikan wawasan berharga bagi pengambilan keputusan strategis.";

        $response = $this->post('/scan/text', [
            'title' => 'Uji Skripsi AI',
            'text' => $aiText,
        ]);

        $report = ScanReport::first();
        $this->assertNotNull($report);
        $this->assertGreaterThan(60, $report->overall_ai_score);
        $response->assertRedirect(route('detector.report', $report->uuid));

        $reportPage = $this->get(route('detector.report', $report->uuid));
        $reportPage->assertStatus(200);
        $reportPage->assertSee('ORIGINALITY &amp; AI REPORT', false);
        $reportPage->assertSee('hl-ai-red');
        $reportPage->assertSee('FULL AI');
        $reportPage->assertSee('AI HUMANIZER');
        $reportPage->assertSee('Download Full PDF');
        $reportPage->assertDontSee('Ringkasan (Layer 1');
    }

    public function test_academic_ai_detector_avoids_false_positive_on_human_field_observation(): void
    {
        $humanText = "Berdasarkan observasi awal di Gudang PT Sinar Makmur pada tanggal 12 Maret 2026, pencatatan stok barang masuk dan keluar masih dilakukan secara manual menggunakan buku folio. Akibatnya, petugas sering menemukan selisih antara catatan stok dengan jumlah fisik di rak saat pengiriman ramai.\n\nMenurut wawancara dengan kepala gudang, Bapak Hendra, proses rekap bulanan rata-rata memakan waktu tiga hari kerja penuh dan pernah menyebabkan keterlambatan pengiriman ke toko cabang di Bekasi.";

        $this->post('/scan/text', [
            'title' => 'Uji Observasi Manusia',
            'text' => $humanText,
        ]);

        $report = ScanReport::latest('id')->first();
        $this->assertNotNull($report);
        $this->assertLessThan(20, $report->overall_ai_score);
    }

    public function test_image_scan_generates_turnitin_report(): void
    {
        $pngHeader = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $pngWithAiText = $pngHeader . 'Stable Diffusion parameters: Negative prompt: blurry, Steps: 30, CFG scale: 7';
        $tmpPath = tempnam(sys_get_temp_dir(), 'ai_img_') . '.png';
        file_put_contents($tmpPath, $pngWithAiText);

        $file = new UploadedFile($tmpPath, 'sample_sd.png', 'image/png', null, true);

        $response = $this->post('/scan/image', [
            'title' => 'Uji Gambar AI',
            'image' => $file,
            'ela_score' => 72,
            'noise_uniformity' => 68,
        ]);

        @unlink($tmpPath);

        $report = ScanReport::where('type', 'image')->first();
        $this->assertNotNull($report);
        $this->assertGreaterThan(70, $report->overall_ai_score);
        $response->assertRedirect(route('detector.report', $report->uuid));
    }

    public function test_excluded_pages_parser_supports_commas_and_ranges(): void
    {
        $extractor = new DocumentExtractorService();
        $this->assertSame([1, 5, 6], $extractor->parseExcludedPages('1,5,6'));
        $this->assertSame([1, 4, 5, 6, 7, 10], $extractor->parseExcludedPages('1,4-7,10'));
        $this->assertSame([1, 2, 3, 10], $extractor->parseExcludedPages(' 1-3 , 10 '));
        $this->assertSame([16, 17, 18, 19, 20], $extractor->parseExcludedPages('16-20'));

        $included = array_values(array_diff(range(1, 30), $extractor->parseExcludedPages('16-20')));
        $this->assertSame('1-15, 21-30', $extractor->formatPageRanges($included));
        $this->assertSame('16-20', $extractor->formatPageRanges([16, 17, 18, 19, 20]));
    }

    public function test_gemini_layer2_merges_forensic_score_and_highlights(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'overall_ai_score' => 80,
                                'ai_pure_pct' => 25,
                                'ai_humanized_pct' => 55,
                                'summary' => 'Terdeteksi pola AI-Humanized dan style shift antar-paragraf.',
                                'flagged_paragraphs' => [[
                                    'index' => 1,
                                    'level' => 'high',
                                    'score' => 82,
                                    'category' => 'ai_humanized',
                                    'reason' => 'Sisipan opini artifisial khas AI-humanizer.',
                                ]],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $text = "Bagi saya, selisih porsi kedua pos ini paling jujur menyingkap apakah sebuah bisnis termasuk padat modal atau ringan. Di atas kertas pola ini tampak sangat rapi, padahal pada praktiknya banyak kendala terjadi di lapangan.";

        $response = $this->withSession(['gemini_api_key' => 'test-key-123'])
            ->post('/scan/text', [
                'title' => 'Uji Gemini Layer 2',
                'text' => $text,
                'excluded_pages' => '1,4-7,10',
            ]);

        $report = ScanReport::latest('id')->first();
        $this->assertNotNull($report);
        $this->assertSame(80, $report->overall_ai_score); // 25% Full AI + 55% AI Humanizer = 80%
        $this->assertSame(25, $report->ai_pure_score);
        $this->assertSame(55, $report->ai_humanized_score);
        $this->assertSame('1,4,5,6,7,10', $report->excluded_pages);
        $response->assertRedirect(route('detector.report', $report->uuid));

        $page = $this->get(route('detector.report', $report->uuid));
        $page->assertStatus(200);
        $page->assertSee('Hal. 1, 4, 5, 6, 7, 10');
        $page->assertSee('hl-ai-orange');
        $page->assertDontSee('Engine: <strong>academic-ai-detector</strong>', false);
    }
}
