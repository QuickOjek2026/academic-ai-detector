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
                                'overall_ai_score' => 99, // ignored: must be computed per-word from flagged paragraphs
                                'ai_pure_pct' => 50,
                                'ai_humanized_pct' => 49,
                                'summary' => 'Terdeteksi campuran Full AI dan AI-Humanizer.',
                                'flagged_paragraphs' => [
                                    [
                                        'index' => 1,
                                        'level' => 'high',
                                        'score' => 88,
                                        'category' => 'ai_pure',
                                        'reason' => 'Gaya ensiklopedis standar AI.',
                                    ],
                                    [
                                        'index' => 2,
                                        'level' => 'high',
                                        'score' => 82,
                                        'category' => 'ai_humanized',
                                        'reason' => 'Sisipan opini artifisial khas AI-humanizer.',
                                    ],
                                ],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        // 3 paragraphs: P1 (Full AI, 30 words), P2 (AI Humanizer, 30 words), P3 (Human field observation, 30 words)
        $p1 = "Transformasi digital merupakan keniscayaan strategis dalam lanskap bisnis modern yang terus berkembang pesat setiap tahun guna mendorong inovasi operasional perusahaan secara menyeluruh serta menciptakan keunggulan kompetitif berkelanjutan bagi organisasi bisnis masa kini.";
        $p2 = "Bagi saya, selisih porsi kedua pos ini paling jujur menyingkap apakah sebuah bisnis termasuk padat modal atau ringan. Di atas kertas pola ini tampak rapi, padahal pada praktiknya banyak kendala operasional muncul.";
        $p3 = "Berdasarkan wawancara langsung dengan Bapak Hendra di gudang Bekasi pada tanggal 12 Maret 2026, pencatatan stok masih memakai buku tulis harian sehingga petugas sering menemukan selisih fisik barang saat pengiriman sangat ramai.";
        $text = "{$p1}\n\n{$p2}\n\n{$p3}";

        $response = $this->withSession(['gemini_api_key' => 'test-key-123'])
            ->post('/scan/text', [
                'title' => 'Uji Gemini Per-Kata',
                'text' => $text,
                'excluded_pages' => '1,4-7,10',
            ]);

        $report = ScanReport::latest('id')->first();
        $this->assertNotNull($report);
        $meta = $report->engines_result[0] ?? [];
        $this->assertSame('word_v6', $meta['calc_version'] ?? null);
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $expectedFull = (int) round(($meta['full_ai_words'] / max(1, $meta['total_words'])) * 100);
        $expectedHum = (int) round(($meta['humanizer_words'] / max(1, $meta['total_words'])) * 100);
        $this->assertSame($expectedFull, $report->ai_pure_score);
        $this->assertSame($expectedHum, $report->ai_humanized_score);
        $this->assertSame($expectedFull + $expectedHum, $report->overall_ai_score);
        $this->assertSame(100 - $report->overall_ai_score, $report->external_api_score);
        $this->assertSame('1,4,5,6,7,10', $report->excluded_pages);
        $response->assertRedirect(route('detector.report', $report->uuid));

        // Second identical scan must return 100% consistent cached result
        $this->withSession(['gemini_api_key' => 'test-key-123'])
            ->post('/scan/text', [
                'title' => 'Uji Konsistensi',
                'text' => $text,
                'excluded_pages' => '1,4-7,10',
            ]);
        $report2 = ScanReport::latest('id')->first();
        $this->assertSame($report->overall_ai_score, $report2->overall_ai_score);
        $this->assertSame($report->ai_pure_score, $report2->ai_pure_score);
        $this->assertSame($report->ai_humanized_score, $report2->ai_humanized_score);

        $page = $this->get(route('detector.report', $report->uuid));
        $page->assertStatus(200);
        $page->assertSee('Diperiksa pada:');
        $page->assertSee('WIB');
        $page->assertSee('Hal. 1, 4, 5, 6, 7, 10');
        $page->assertSee('hl-ai-orange');
        $page->assertDontSee('Engine: <strong>academic-ai-detector</strong>', false);
    }

    public function test_ai_generated_conceptual_bmc_table_is_detected(): void
    {
        $bmcTable = implode("\n\n", [
            '2 Value Propositions Pasang rapi, teknisi dekat, respons gangguan jelas, tagihan transparan.',
            '3 Channels Kunjungan langsung, WhatsApp, situs web, media sosial, dan rekomendasi pelanggan.',
            '4 Customer Relationships Nomor layanan, tiket gangguan, pengecekan berkala, dan potongan untuk rujukan.',
            '5 Revenue Streams Langganan bulanan, biaya pasang, dan paket perawatan.',
            '6 Key Resources PKS dengan ISP berizin, teknisi, kas, perangkat, dan sistem tagihan.',
            '7 Key Activities Survei lokasi, pemasangan, perawatan, penagihan, dan pelaporan pelanggan ke ISP.',
            '8 Key Partnerships Satu ISP induk, pemasok perangkat, payment gateway, pengelola ruko atau kos.',
            '9 Cost Structure Biaya layanan ke ISP, perangkat, gaji, sewa, pemasaran, perizinan, dan pajak.',
        ]);

        $response = $this->post('/scan/text', [
            'title' => 'Uji Tabel BMC AI PT Nauwalra',
            'text' => $bmcTable,
        ]);

        $report = ScanReport::latest('id')->first();
        $this->assertNotNull($report);
        $this->assertGreaterThanOrEqual(80, $report->overall_ai_score);
        $response->assertRedirect(route('detector.report', $report->uuid));
    }
}
