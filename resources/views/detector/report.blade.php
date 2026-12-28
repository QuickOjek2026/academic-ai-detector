@extends('layouts.app')

@section('title', 'Originality Report — ' . $report->title)

@section('topbar-actions')
  @if($report->pdf_path)
    <a href="{{ route('detector.report.pdf', $report->uuid) }}" target="_blank" class="btn btn-dark">Unduh PDF Asli</a>
  @endif
  <button type="button" id="btnDownloadFullPdf" class="btn btn-primary" onclick="downloadFullAnnotatedPdf()">
    Download Full PDF (Hasil &amp; Warna)
  </button>
@endsection

@push('styles')
<style>
  .turnitin-layout {
    display: grid;
    grid-template-columns: 1fr 395px;
    gap: 20px;
    align-items: start;
  }
  @media (max-width: 980px) {
    .turnitin-layout { grid-template-columns: 1fr; }
  }

  /* RIGHT PANEL: Clean Turnitin Originality Report Card (matching reference screenshot) */
  .turnitin-card {
    background: #ffffff;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    padding: 22px 24px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
  }
  .t-doc-name {
    font-size: 1.05rem;
    font-weight: 500;
    color: #111827;
    padding-bottom: 10px;
    border-bottom: 1px solid #9ca3af;
    word-break: break-word;
  }
  .t-section-label {
    font-size: 0.72rem;
    font-weight: 700;
    color: #dc2626;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    margin: 12px 0 8px 0;
  }
  .t-metrics-row {
    display: grid;
    grid-template-columns: 1.3fr 1fr 1fr 1fr;
    gap: 8px;
    align-items: end;
    padding-bottom: 16px;
    border-bottom: 1px solid #9ca3af;
  }
  .t-big-index {
    font-size: 2.6rem;
    font-weight: 400;
    color: #dc2626;
    line-height: 1;
  }
  .t-big-index span { font-size: 1.15rem; font-weight: 600; }
  .t-sub-num {
    font-size: 1.7rem;
    font-weight: 400;
    color: #111827;
    line-height: 1;
  }
  .t-sub-num span { font-size: 0.9rem; }
  .t-metric-cap {
    font-size: 0.62rem;
    font-weight: 700;
    color: #374151;
    text-transform: uppercase;
    margin-top: 6px;
    letter-spacing: 0.02em;
  }
  .t-source-list { margin-top: 10px; }
  .t-source-item {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding: 11px 0;
    border-bottom: 1px solid #e5e7eb;
  }
  .t-source-item:last-child { border-bottom: none; }
  .t-source-left { display: flex; align-items: flex-start; gap: 12px; }
  .t-num-box {
    width: 24px;
    height: 24px;
    min-width: 24px;
    color: #ffffff;
    font-weight: 700;
    font-size: 0.82rem;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 2px;
    margin-top: 2px;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  .t-source-title { font-size: 0.9rem; font-weight: 500; line-height: 1.3; }
  .t-source-sub { font-size: 0.72rem; color: #6b7280; margin-top: 2px; }
  .t-source-pct { font-size: 1.4rem; font-weight: 400; color: #111827; white-space: nowrap; }
  .t-source-pct span { font-size: 0.85rem; }

  /* LEFT PANEL: Document / PDF Viewer */
  .viewer-card {
    background: #ffffff;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    padding: 20px 24px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.04);
  }
  .viewer-tabs {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
    border-bottom: 2px solid #e2e8f0;
    margin-bottom: 16px;
  }
  .v-tab {
    padding: 9px 15px;
    background: transparent;
    border: none;
    border-bottom: 3px solid transparent;
    margin-bottom: -2px;
    font-size: 0.88rem;
    font-weight: 700;
    color: #64748b;
    cursor: pointer;
  }
  .v-tab.active {
    color: #dc2626;
    border-bottom-color: #dc2626;
  }
  .v-pane { display: none; }
  .v-pane.active { display: block; }

  .viewer-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 16px;
    padding-bottom: 10px;
    border-bottom: 1px solid #e2e8f0;
  }
  .para-block {
    margin-bottom: 14px;
    text-align: justify;
    font-size: 0.96rem;
    line-height: 1.8;
  }
  .hl-ai-red {
    background: #fecaca;
    border-bottom: 2px solid #dc2626;
    padding: 2px 3px;
    border-radius: 3px;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  .hl-ai-orange {
    background: #fed7aa;
    border-bottom: 2px solid #ea580c;
    padding: 2px 3px;
    border-radius: 3px;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  .hl-yellow-high {
    background: #fecaca;
    padding: 2px 3px;
    border-radius: 3px;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  .hl-yellow-med {
    background: #fed7aa;
    padding: 2px 3px;
    border-radius: 3px;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  .src-badge {
    display: inline-block;
    font-size: 0.7rem;
    font-weight: 800;
    color: #fff;
    padding: 0 5px;
    border-radius: 3px;
    margin-right: 4px;
    vertical-align: middle;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  .reason-note {
    display: block;
    font-size: 0.76rem;
    color: #854d0e;
    margin-top: 3px;
  }

  /* PDF.js Annotated Canvas Viewer */
  .pdf-chrome {
    background: #334155;
    border-radius: 8px;
    overflow: hidden;
    border: 1px solid #1e293b;
  }
  .pdf-chrome-bar {
    background: #1e293b;
    color: #f8fafc;
    padding: 10px 14px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    font-size: 0.82rem;
  }
  .pdf-legend-bar {
    background: #f8fafc;
    border-bottom: 1px solid #cbd5e1;
    padding: 8px 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    font-size: 0.8rem;
    color: #334155;
  }
  .pdf-pages-stage {
    padding: 20px;
    max-height: 820px;
    overflow: auto;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 20px;
  }
  .pdf-page-wrap {
    position: relative;
    background: #ffffff;
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.35);
    line-height: 0;
  }
  .pdf-page-wrap canvas.pdf-overlay {
    position: absolute;
    top: 0;
    left: 0;
    pointer-events: none;
  }
  .pdf-page-num {
    position: absolute;
    bottom: 8px;
    right: 10px;
    background: rgba(15, 23, 42, 0.72);
    color: #fff;
    font-size: 0.7rem;
    padding: 2px 7px;
    border-radius: 4px;
    line-height: 1.3;
  }

  .a4-sheet {
    background: #ffffff;
    width: 100%;
    max-width: 720px;
    min-height: 920px;
    padding: 38px 42px;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35);
    color: #111827;
    transform-origin: top center;
    transition: transform 0.15s ease;
  }

  /* Image Report */
  .img-compare {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
    margin-bottom: 20px;
  }
  @media (max-width: 720px) { .img-compare { grid-template-columns: 1fr; } }
  .img-frame {
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    padding: 10px;
    background: #f8fafc;
    text-align: center;
  }
  .img-frame img { max-width: 100%; max-height: 360px; border-radius: 6px; }
  .meta-table { width: 100%; border-collapse: collapse; font-size: 0.88rem; }
  .meta-table th, .meta-table td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; text-align: left; }
  .meta-table th { width: 38%; background: #f8fafc; color: #334155; }

  @media print {
    .turnitin-layout { display: block; }
    .turnitin-card { margin-bottom: 20px; page-break-after: always; }
    .viewer-tabs, .viewer-toolbar, .pdf-chrome-bar, .pdf-legend-bar { display: none !important; }
    .pdf-chrome { background: #fff; border: none; }
    .pdf-pages-stage { max-height: none; overflow: visible; padding: 0; }
    .pdf-page-wrap { box-shadow: none; page-break-after: always; }
  }
</style>
@endpush

@section('content')
@php
  $sourceColors = [
    1 => '#dc2626', // Full AI = Red
    2 => '#ea580c', // AI Humanizer = Orange
  ];
  $hasPdf = (bool) $report->pdf_path;
  $engineMeta = $report->engines_result[0] ?? [];
  $excludedPagesList = [];
  if (!empty($report->excluded_pages)) {
      $excludedPagesList = array_values(array_filter(array_map('intval', explode(',', $report->excluded_pages))));
  }
@endphp

<div class="turnitin-layout">
  <!-- LEFT: INTERACTIVE PDF.JS ANNOTATED VIEWER + TEXT VIEWER -->
  <div class="viewer-card">
    <div class="viewer-tabs no-print">
      @if($hasPdf)
        <button type="button" class="v-tab active" onclick="switchViewPane('pdf-annotated', this)">
          PDF View (Asli + Highlight AI)
        </button>
      @endif
      <button type="button" class="v-tab {{ $hasPdf ? '' : 'active' }}" onclick="switchViewPane('highlight', this)">
        {{ $report->type === 'text' ? 'Teks Stabilo AI' : 'Analisis Forensik Gambar' }}
      </button>
      <button type="button" class="v-tab" onclick="switchViewPane('pdf-a4', this)">
        PDF View (Pratinjau Laporan A4)
      </button>
    </div>

    <!-- PANE 0 (DEFAULT FOR PDF): ANNOTATED ORIGINAL PDF WITH YELLOW OVERLAYS ONLY FOR AI -->
    @if($hasPdf)
      <div id="pane-pdf-annotated" class="v-pane active">
        <div class="pdf-chrome">
          <div class="pdf-chrome-bar no-print">
            <div>
              <strong>PDF View Asli:</strong> {{ $report->filename }}
              <span id="pdfPageInfo" style="margin-left:8px;color:#cbd5e1;">(Memuat PDF...)</span>
            </div>
            <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
              <button type="button" class="btn btn-dark" style="padding:4px 9px;font-size:0.78rem;" onclick="changePdfZoom(-0.15)">−</button>
              <span id="pdfZoomLabel" style="font-size:0.78rem;min-width:40px;text-align:center;">120%</span>
              <button type="button" class="btn btn-dark" style="padding:4px 9px;font-size:0.78rem;" onclick="changePdfZoom(0.15)">+</button>
              <button type="button" class="btn btn-dark" style="padding:4px 9px;font-size:0.78rem;" onclick="prevPdfPage()">‹ Prev</button>
              <button type="button" class="btn btn-dark" style="padding:4px 9px;font-size:0.78rem;" onclick="nextPdfPage()">Next ›</button>
              <button type="button" class="btn btn-primary" style="padding:4px 10px;font-size:0.78rem;" id="btnRenderAll" onclick="toggleRenderAllPages()">Tampilkan Semua</button>
            </div>
          </div>

          <div class="pdf-legend-bar no-print">
            <div style="display:flex;gap:14px;flex-wrap:wrap;align-items:center;">
              <span><span style="display:inline-block;width:14px;height:12px;background:rgba(239,68,68,0.45);border:1px solid #dc2626;vertical-align:middle;margin-right:4px;"></span><strong>Merah</strong>: Full AI</span>
              <span><span style="display:inline-block;width:14px;height:12px;background:rgba(249,115,22,0.45);border:1px solid #ea580c;vertical-align:middle;margin-right:4px;"></span><strong>Orange</strong>: AI Humanizer</span>
              <span><span style="display:inline-block;width:14px;height:12px;background:#ffffff;border:1px solid #cbd5e1;vertical-align:middle;margin-right:4px;"></span><strong>Tanpa Warna</strong>: Tidak Terdeteksi AI</span>
            </div>
          </div>

          <div id="pdfPagesStage" class="pdf-pages-stage">
            <div style="color:#e2e8f0;padding:40px;font-size:0.9rem;">Memuat halaman PDF asli dan memetakan highlight AI...</div>
          </div>
        </div>
      </div>
    @endif

    <!-- PANE 1: HIGHLIGHTED TEXT / IMAGE FORENSICS -->
    <div id="pane-highlight" class="v-pane {{ $hasPdf ? '' : 'active' }}">
      <div class="viewer-toolbar no-print">
        <div>
          <strong style="font-size:1.05rem;">{{ $report->title }}</strong>
          <div style="font-size:0.8rem;color:#64748b;">
            {{ $report->filename }} &bull;
            @if($report->type === 'text')
              {{ number_format($report->word_count) }} kata
            @else
              {{ $report->image_forensics['dimensions'] ?? '-' }} px &bull; {{ $report->image_forensics['size_kb'] ?? '-' }} KB
            @endif
          </div>
        </div>

        @if($report->type === 'text')
          <div style="display:flex;gap:12px;font-size:0.8rem;align-items:center;">
            <span><span style="display:inline-block;width:12px;height:12px;background:#fecaca;border:1px solid #dc2626;vertical-align:middle;margin-right:4px;"></span><strong>Merah</strong>: Full AI</span>
            <span><span style="display:inline-block;width:12px;height:12px;background:#fed7aa;border:1px solid #ea580c;vertical-align:middle;margin-right:4px;"></span><strong>Orange</strong>: AI Humanizer</span>
          </div>
        @endif
      </div>

      @if($report->type === 'text')
        <div id="docViewer">
          @foreach(($report->paragraphs_result ?? []) as $p)
            @php
              $sid = $p['source_id'] ?? null;
              $color = $sid ? ($sourceColors[$sid] ?? '#dc2626') : null;
            @endphp
            <div class="para-block">
              @if(($p['level'] ?? 'none') !== 'none')
                @php $isHumanizer = (($p['source_id'] ?? 1) === 2); @endphp
                <span class="ai-span {{ $isHumanizer ? 'hl-ai-orange' : 'hl-ai-red' }}">
                  <span class="src-badge" style="background:{{ $isHumanizer ? '#ea580c' : '#dc2626' }}">{{ $isHumanizer ? '2' : '1' }}</span>
                  {{ $p['text'] }}
                </span>
                @if(!empty($p['reasons']))
                  <span class="reason-note" style="color:{{ $isHumanizer ? '#9a3412' : '#991b1b' }};">
                    {{ $isHumanizer ? 'AI Humanizer' : 'Full AI' }} ({{ $p['risk_score'] }}%): {{ implode(' • ', $p['reasons']) }}
                  </span>
                @endif
              @else
                {{ $p['text'] }}
              @endif
            </div>
          @endforeach
        </div>
      @else
        <div class="img-compare">
          <div class="img-frame">
            <div style="font-size:0.82rem;font-weight:700;margin-bottom:8px;">Gambar Asli yang Diperiksa</div>
            @if($report->image_preview)
              <img src="{{ $report->image_preview }}" alt="Original Image" />
            @endif
          </div>
          <div class="img-frame">
            <div style="font-size:0.82rem;font-weight:700;margin-bottom:8px;">Error Level Analysis (ELA) Heatmap</div>
            @if($report->ela_preview)
              <img src="{{ $report->ela_preview }}" alt="ELA Heatmap" />
            @else
              <div style="padding:40px 10px;color:#64748b;font-size:0.85rem;">Heatmap ELA tidak tersedia.</div>
            @endif
          </div>
        </div>

        <h3 style="margin:0 0 10px 0;font-size:1rem;">Detail Forensik Metadata &amp; Sinyal Gambar</h3>
        <table class="meta-table">
          <tr><th>Dimensi &amp; Ukuran</th><td>{{ $report->image_forensics['dimensions'] ?? '-' }} px ({{ $report->image_forensics['size_kb'] ?? '-' }} KB, {{ $report->image_forensics['mime'] ?? '-' }})</td></tr>
          <tr>
            <th>Signature Generator AI / C2PA</th>
            <td>
              @if(!empty($report->image_forensics['matched_signatures']))
                <span class="hl-yellow-high"><strong>{{ implode(', ', $report->image_forensics['matched_signatures']) }}</strong></span>
              @else
                Tidak ditemukan tag teks generator AI pada header/chunk file.
              @endif
            </td>
          </tr>
          <tr>
            <th>Keberadaan EXIF Kamera Asli</th>
            <td>
              @if($report->image_forensics['has_camera_exif'] ?? false)
                Ada (terdeteksi informasi perangkat kamera)
              @else
                <span class="hl-yellow-med">Tidak ada EXIF kamera asli (Make/Model/ISO kosong)</span>
              @endif
            </td>
          </tr>
          <tr><th>Pola Resolusi Generator AI</th><td>{{ ($report->image_forensics['is_ai_resolution'] ?? false) ? 'Ya (sesuai ukuran kanvas default generator AI)' : 'Tidak standar generator AI' }}</td></tr>
          <tr><th>Skor Visual ELA / Noise</th><td>ELA: <strong>{{ $report->image_forensics['ela_score'] ?? '-' }}%</strong> | Keseragaman Noise: <strong>{{ $report->image_forensics['noise_uniformity'] ?? '-' }}%</strong></td></tr>
        </table>
      @endif
    </div>

    <!-- PANE 2: A4 TURNITIN REPORT PDF VIEWER PREVIEW -->
    <div id="pane-pdf-a4" class="v-pane">
      <div class="pdf-chrome">
        <div class="pdf-chrome-bar no-print">
          <span><strong>Pratinjau PDF Laporan A4:</strong> {{ $report->filename }}</span>
          <div style="display:flex;gap:6px;align-items:center;">
            <button type="button" class="btn btn-dark" style="padding:4px 10px;font-size:0.78rem;" onclick="zoomA4(-0.1)">−</button>
            <span id="zoomLabel" style="font-size:0.78rem;min-width:42px;text-align:center;">100%</span>
            <button type="button" class="btn btn-dark" style="padding:4px 10px;font-size:0.78rem;" onclick="zoomA4(0.1)">+</button>
            <button type="button" class="btn btn-primary" style="padding:4px 10px;font-size:0.78rem;" onclick="window.print()">Unduh / Cetak PDF</button>
          </div>
        </div>
        <div class="pdf-pages-stage">
          <div id="a4Sheet" class="a4-sheet">
            <div style="border-bottom:2px solid #dc2626;padding-bottom:10px;margin-bottom:18px;display:flex;justify-content:space-between;align-items:flex-end;">
              <div>
                <div style="font-size:0.72rem;font-weight:700;color:#dc2626;letter-spacing:0.05em;">ORIGINALITY &amp; AI DETECTION REPORT</div>
                <div style="font-size:1.15rem;font-weight:700;margin-top:2px;">{{ $report->title }}</div>
                <div style="font-size:0.78rem;color:#6b7280;">{{ $report->filename }} &bull; {{ $report->created_at->format('d M Y H:i') }}</div>
              </div>
              <div style="text-align:right;">
                <div style="font-size:2.2rem;font-weight:700;color:#dc2626;line-height:1;">{{ $report->overall_ai_score }}%</div>
                <div style="font-size:0.65rem;font-weight:700;color:#374151;">AI DETECTION INDEX</div>
              </div>
            </div>

            @if($report->type === 'text')
              @foreach(($report->paragraphs_result ?? []) as $p)
                <p style="margin:0 0 10px 0;text-align:justify;font-size:0.88rem;line-height:1.7;">
                  @if(($p['level'] ?? 'none') !== 'none')
                    <span class="{{ (($p['source_id'] ?? 1) === 2) ? 'hl-ai-orange' : 'hl-ai-red' }}">{{ $p['text'] }}</span>
                  @else
                    {{ $p['text'] }}
                  @endif
                </p>
              @endforeach
            @else
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:16px;">
                @if($report->image_preview)
                  <img src="{{ $report->image_preview }}" style="width:100%;border:1px solid #cbd5e1;border-radius:4px;" alt="Original" />
                @endif
                @if($report->ela_preview)
                  <img src="{{ $report->ela_preview }}" style="width:100%;border:1px solid #cbd5e1;border-radius:4px;" alt="ELA" />
                @endif
              </div>
              <p style="font-size:0.86rem;">Dimensi: <strong>{{ $report->image_forensics['dimensions'] ?? '-' }} px</strong> | Skor Metadata: <strong>{{ $report->ai_pure_score }}%</strong> | Skor Visual ELA: <strong>{{ $report->ai_humanized_score }}%</strong></p>
            @endif
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- RIGHT: CLEAN TURNITIN ORIGINALITY REPORT CARD (MATCHING REFERENCE SCREENSHOT) -->
  <aside class="turnitin-card">
    <div class="t-doc-name">
      {{ $report->filename }}
      <div style="font-size:0.75rem;font-weight:400;color:#6b7280;margin-top:4px;">
        Diperiksa pada: {{ $report->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
      </div>
    </div>
    <div class="t-section-label">ORIGINALITY &amp; AI REPORT</div>

    <div class="t-metrics-row">
      <div>
        <div class="t-big-index">{{ $report->overall_ai_score }}<span>%</span></div>
        <div class="t-metric-cap">AI DETECTION INDEX</div>
      </div>
      <div>
        <div class="t-sub-num" style="color:#dc2626;">{{ $report->ai_pure_score }}<span>%</span></div>
        <div class="t-metric-cap">{{ $report->type === 'text' ? 'FULL AI' : 'METADATA' }}</div>
      </div>
      <div>
        <div class="t-sub-num" style="color:#ea580c;">{{ $report->ai_humanized_score }}<span>%</span></div>
        <div class="t-metric-cap">{{ $report->type === 'text' ? 'AI HUMANIZER' : 'VISUAL ELA' }}</div>
      </div>
      <div>
        <div class="t-sub-num">{{ $report->external_api_score !== null ? $report->external_api_score : '—' }}<span>{{ $report->external_api_score !== null ? '%' : '' }}</span></div>
        <div class="t-metric-cap">{{ $report->type === 'text' ? 'NON-AI' : 'EXT API' }}</div>
      </div>
    </div>

    <div class="t-section-label" style="margin-top:14px;">PRIMARY SOURCES / INDICATORS</div>
    <div class="t-source-list">
      @forelse(($report->primary_sources ?? []) as $src)
        <div class="t-source-item">
          <div class="t-source-left">
            <div class="t-num-box" style="background:{{ $src['color'] ?? '#dc2626' }}">{{ $src['id'] }}</div>
            <div>
              <div class="t-source-title" style="color:{{ $src['color'] ?? '#dc2626' }}">{{ $src['name'] }}</div>
              <div class="t-source-sub">{{ $src['type'] }}</div>
            </div>
          </div>
          <div class="t-source-pct">{{ $src['percentage'] }}<span>%</span></div>
        </div>
      @empty
        <div style="font-size:0.86rem;color:#16a34a;padding:10px 0;">
          Tidak ada indikasi kuat pola AI yang melewati ambang batas.
        </div>
      @endforelse
    </div>

    @if(!empty($excludedPagesList))
      <div style="margin-top:12px;padding:10px 12px;background:#fefce8;border:1px solid #fde047;border-radius:6px;font-size:0.76rem;color:#854d0e;line-height:1.5;">
        @if(!empty($engineMeta['included_pages_ranges']))
          <div><strong>Basis Hitungan % (100%):</strong> Hal. {{ $engineMeta['included_pages_ranges'] }} ({{ $engineMeta['included_pages_count'] ?? '?' }} dari {{ $engineMeta['total_pages'] ?? '?' }} hal.)</div>
        @endif
        <div><strong>Halaman Dikecualikan (tidak masuk % &amp; bukan Non-AI):</strong> Hal. {{ !empty($engineMeta['excluded_pages_ranges']) ? $engineMeta['excluded_pages_ranges'] : implode(', ', $excludedPagesList) }} ({{ count($excludedPagesList) }} hal.)</div>
      </div>
    @endif
  </aside>
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
@if($hasPdf)
  <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
@endif
<script>
  function switchViewPane(name, btn) {
    document.querySelectorAll('.v-tab').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.v-pane').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    const pane = document.getElementById('pane-' + name);
    if (pane) pane.classList.add('active');
  }

  function setHighlightMode(mode) {
    const spans = document.querySelectorAll('.ai-span');
    spans.forEach(el => {
      if (mode === 'yellow') {
        el.style.background = el.dataset.level === 'high' ? '#fde047' : '#fef9c3';
        el.style.borderBottom = 'none';
      } else {
        const c = el.dataset.color || '#dc2626';
        el.style.background = c + '24';
        el.style.borderBottom = '2px solid ' + c;
      }
    });
    document.getElementById('btnModeYellow').style.background = mode === 'yellow' ? '#fefce8' : '#fff';
    document.getElementById('btnModeTurnitin').style.background = mode === 'turnitin' ? '#fee2e2' : '#fff';
  }

  let a4Scale = 1.0;
  function zoomA4(delta) {
    a4Scale = Math.max(0.6, Math.min(1.4, Math.round((a4Scale + delta) * 10) / 10));
    const sheet = document.getElementById('a4Sheet');
    if (sheet) sheet.style.transform = `scale(${a4Scale})`;
    const lbl = document.getElementById('zoomLabel');
    if (lbl) lbl.textContent = Math.round(a4Scale * 100) + '%';
  }

  // --- PDF.js Annotated Highlight Overlay Engine (AI-only highlights) ---
  @if($hasPdf)
  const PDF_URL = @json(route('detector.report.pdf', $report->uuid));
  const DETECTED_PARAGRAPHS = @json($report->paragraphs_result ?? []);
  const EXCLUDED_PAGES = new Set(@json($excludedPagesList));

  let pdfDoc = null;
  let currentPdfPage = 1;
  let pdfScale = 1.2;
  let renderAllMode = false;

  const normParagraphs = DETECTED_PARAGRAPHS.map(p => ({
    norm: normalizeForMatch(p.text || ''),
    level: p.level || 'none',
    sourceId: p.source_id || 1,
    score: p.risk_score || 0
  })).filter(p => p.norm.length >= 12);

  function normalizeForMatch(str) {
    return String(str).toLowerCase().replace(/[^a-z0-9\u00c0-\u024f]+/g, ' ').trim();
  }

  function classifyPdfTextSpan(lineText) {
    const clean = normalizeForMatch(lineText);
    if (clean.length < 12) return 'skip';

    const words = clean.split(' ').filter(Boolean);
    if (words.length < 3) return 'skip';

    // 1. Exact consecutive substring match inside a flagged paragraph
    let matched = null;
    for (const p of normParagraphs) {
      if (p.level !== 'none' && p.norm.includes(clean)) {
        matched = p;
        if (p.sourceId === 1) return 'full_ai';
      }
    }
    if (matched) return matched.sourceId === 2 ? 'humanizer' : 'full_ai';

    // 2. Consecutive N-gram match (handles PDF line-wrap hyphens/spacing WITHOUT bag-of-words false positives)
    const gramSize = words.length >= 5 ? 5 : 4;
    if (words.length >= gramSize) {
      for (const p of normParagraphs) {
        if (p.level === 'none') continue;
        for (let i = 0; i <= words.length - gramSize; i++) {
          const ngram = words.slice(i, i + gramSize).join(' ');
          if (ngram.length >= 18 && p.norm.includes(ngram)) {
            return p.sourceId === 2 ? 'humanizer' : 'full_ai';
          }
        }
      }
    }
    return 'none';
  }

  async function initPdfAnnotatedViewer() {
    if (typeof pdfjsLib === 'undefined') {
      document.getElementById('pdfPagesStage').innerHTML =
        '<div style="color:#fca5a5;padding:30px;">PDF.js gagal dimuat (cek koneksi internet CDN). Anda tetap dapat mengunduh PDF asli dari tombol di atas.</div>';
      return;
    }

    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

    try {
      pdfDoc = await pdfjsLib.getDocument(PDF_URL).promise;
      await renderVisiblePdfPages();
    } catch (err) {
      document.getElementById('pdfPagesStage').innerHTML =
        '<div style="color:#fca5a5;padding:30px;">Gagal merender PDF: ' + err.message + '</div>';
    }
  }

  async function renderVisiblePdfPages() {
    if (!pdfDoc) return;
    const stage = document.getElementById('pdfPagesStage');
    stage.innerHTML = '';

    const total = pdfDoc.numPages;
    const infoEl = document.getElementById('pdfPageInfo');
    if (renderAllMode) {
      infoEl.textContent = `(Menampilkan semua ${total} halaman)`;
      for (let p = 1; p <= total; p++) {
        await renderSinglePdfPage(p, stage);
      }
    } else {
      infoEl.textContent = `(Halaman ${currentPdfPage} dari ${total})`;
      await renderSinglePdfPage(currentPdfPage, stage);
    }
  }

  async function renderSinglePdfPage(pageNum, container) {
    const page = await pdfDoc.getPage(pageNum);
    const viewport = page.getViewport({ scale: pdfScale });
    const dpr = Math.min(2, window.devicePixelRatio || 1);

    const wrap = document.createElement('div');
    wrap.className = 'pdf-page-wrap';
    wrap.style.width = viewport.width + 'px';
    wrap.style.height = viewport.height + 'px';

    const pdfCanvas = document.createElement('canvas');
    pdfCanvas.width = Math.floor(viewport.width * dpr);
    pdfCanvas.height = Math.floor(viewport.height * dpr);
    pdfCanvas.style.width = viewport.width + 'px';
    pdfCanvas.style.height = viewport.height + 'px';

    const overlayCanvas = document.createElement('canvas');
    overlayCanvas.className = 'pdf-overlay';
    overlayCanvas.width = Math.floor(viewport.width * dpr);
    overlayCanvas.height = Math.floor(viewport.height * dpr);
    overlayCanvas.style.width = viewport.width + 'px';
    overlayCanvas.style.height = viewport.height + 'px';

    const isExcludedPage = EXCLUDED_PAGES.has(pageNum);
    const numBadge = document.createElement('div');
    numBadge.className = 'pdf-page-num';
    numBadge.textContent = isExcludedPage ? ('Hal. ' + pageNum + ' (Dikecualikan)') : ('Hal. ' + pageNum);
    if (isExcludedPage) {
      numBadge.style.background = 'rgba(180, 83, 9, 0.9)';
    }

    wrap.appendChild(pdfCanvas);
    wrap.appendChild(overlayCanvas);
    wrap.appendChild(numBadge);
    container.appendChild(wrap);

    const ctx = pdfCanvas.getContext('2d');
    ctx.scale(dpr, dpr);
    await page.render({ canvasContext: ctx, viewport }).promise;

    if (isExcludedPage) return;

    const textContent = await page.getTextContent();
    const octx = overlayCanvas.getContext('2d');
    octx.scale(dpr, dpr);

    const lines = [];
    for (const item of textContent.items) {
      if (!item.str || !item.str.trim()) continue;
      const tx = pdfjsLib.Util.transform(viewport.transform, item.transform);
      const x = tx[4];
      const fontHeight = Math.hypot(tx[2], tx[3]) || (item.height * pdfScale) || 12;
      const y = tx[5] - fontHeight * 0.85;
      const w = Math.max(4, item.width * pdfScale);
      const h = fontHeight * 1.15;

      let line = lines.find(l => Math.abs(l.y - y) <= Math.max(4, fontHeight * 0.45));
      if (!line) {
        line = { y, items: [] };
        lines.push(line);
      }
      line.items.push({ str: item.str, x, y, w, h });
    }

    for (const line of lines) {
      line.items.sort((a, b) => a.x - b.x);
      const lineStr = line.items.map(i => i.str).join(' ');
      const kind = classifyPdfTextSpan(lineStr);
      if (kind === 'skip' || kind === 'none') continue;

      // Red = Full AI, Orange = AI Humanizer
      const fill = kind === 'full_ai'
        ? 'rgba(239, 68, 68, 0.36)'
        : 'rgba(249, 115, 22, 0.38)';

      octx.fillStyle = fill;
      for (const it of line.items) {
        octx.fillRect(it.x - 1, it.y, it.w + 2, it.h);
      }
    }
  }

  function changePdfZoom(delta) {
    pdfScale = Math.max(0.7, Math.min(2.2, Math.round((pdfScale + delta) * 100) / 100));
    document.getElementById('pdfZoomLabel').textContent = Math.round(pdfScale * 100) + '%';
    renderVisiblePdfPages();
  }

  function prevPdfPage() {
    if (!pdfDoc || renderAllMode) return;
    if (currentPdfPage > 1) {
      currentPdfPage--;
      renderVisiblePdfPages();
    }
  }

  function nextPdfPage() {
    if (!pdfDoc || renderAllMode) return;
    if (currentPdfPage < pdfDoc.numPages) {
      currentPdfPage++;
      renderVisiblePdfPages();
    }
  }

  function toggleRenderAllPages() {
    renderAllMode = !renderAllMode;
    document.getElementById('btnRenderAll').textContent = renderAllMode ? 'Mode 1 Halaman' : 'Tampilkan Semua';
    renderVisiblePdfPages();
  }

  document.addEventListener('DOMContentLoaded', initPdfAnnotatedViewer);
  @endif

  // --- Full Annotated PDF Download (Summary Cover + All Pages with Red/Orange AI Highlights) ---
  @php
    $reportMeta = [
      'title' => $report->title,
      'filename' => $report->filename,
      'checkedAt' => $report->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB',
      'type' => $report->type,
      'overall' => $report->overall_ai_score,
      'fullAi' => $report->ai_pure_score,
      'humanizer' => $report->ai_humanized_score,
      'nonAi' => $report->external_api_score,
      'sources' => $report->primary_sources ?? [],
      'excluded' => $excludedPagesList,
      'paragraphs' => $report->paragraphs_result ?? [],
    ];
  @endphp
  const REPORT_META = @json($reportMeta);

  function drawTurnitinSummaryPage(doc) {
    const pageW = doc.internal.pageSize.getWidth();
    let y = 20;

    // Header filename + check timestamp
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(14);
    doc.setTextColor(17, 24, 39);
    const titleLines = doc.splitTextToSize(REPORT_META.filename || REPORT_META.title, pageW - 30);
    doc.text(titleLines, 15, y);
    y += titleLines.length * 6.5 + 1;

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8.5);
    doc.setTextColor(107, 114, 128);
    doc.text(`Diperiksa pada: ${REPORT_META.checkedAt || ''}`, 15, y);
    y += 5;

    doc.setDrawColor(156, 163, 175);
    doc.line(15, y, pageW - 15, y);
    y += 8;

    doc.setFontSize(9);
    doc.setTextColor(220, 38, 38);
    doc.text('ORIGINALITY & AI REPORT', 15, y);
    y += 14;

    // Big AI Detection Index + 3 sub metrics
    doc.setFontSize(32);
    doc.setTextColor(220, 38, 38);
    doc.text(`${REPORT_META.overall}%`, 15, y);

    doc.setFontSize(22);
    doc.setTextColor(220, 38, 38);
    doc.text(`${REPORT_META.fullAi}%`, 68, y);

    doc.setTextColor(234, 88, 12);
    doc.text(`${REPORT_META.humanizer}%`, 112, y);

    doc.setTextColor(17, 24, 39);
    const nonAiVal = REPORT_META.nonAi !== null && REPORT_META.nonAi !== undefined ? `${REPORT_META.nonAi}%` : '-';
    doc.text(nonAiVal, 158, y);

    y += 7;
    doc.setFontSize(8);
    doc.setTextColor(55, 65, 81);
    doc.text('AI DETECTION INDEX', 15, y);
    doc.text(REPORT_META.type === 'text' ? 'FULL AI' : 'METADATA', 68, y);
    doc.text(REPORT_META.type === 'text' ? 'AI HUMANIZER' : 'VISUAL ELA', 112, y);
    doc.text(REPORT_META.type === 'text' ? 'NON-AI' : 'EXT API', 158, y);

    y += 8;
    doc.line(15, y, pageW - 15, y);
    y += 10;

    // Color Legend
    doc.setFillColor(254, 202, 202);
    doc.rect(15, y - 4, 8, 5, 'F');
    doc.setTextColor(17, 24, 39);
    doc.setFontSize(9);
    doc.text('Merah: Full AI (Tulisan AI Murni)', 26, y);

    doc.setFillColor(254, 215, 170);
    doc.rect(95, y - 4, 8, 5, 'F');
    doc.text('Orange: AI Humanizer (Parafrase AI)', 106, y);
    y += 12;

    // Primary Sources
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9);
    doc.setTextColor(220, 38, 38);
    doc.text('PRIMARY SOURCES / INDICATORS', 15, y);
    y += 9;

    for (const src of (REPORT_META.sources || [])) {
      const isHum = src.id === 2;
      doc.setFillColor(isHum ? 234 : 220, isHum ? 88 : 38, isHum ? 12 : 38);
      doc.rect(15, y - 5, 7, 7, 'F');
      doc.setTextColor(255, 255, 255);
      doc.setFontSize(9);
      doc.text(String(src.id), 17.5, y);

      doc.setTextColor(isHum ? 234 : 220, isHum ? 88 : 38, isHum ? 12 : 38);
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(10.5);
      doc.text(String(src.name || ''), 26, y);

      doc.setTextColor(17, 24, 39);
      doc.setFontSize(13);
      doc.text(`${src.percentage}%`, pageW - 15, y, { align: 'right' });

      y += 5;
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(8);
      doc.setTextColor(107, 114, 128);
      doc.text(String(src.type || ''), 26, y);
      y += 10;
    }

    if (REPORT_META.excluded && REPORT_META.excluded.length > 0) {
      y += 4;
      doc.setFillColor(254, 252, 232);
      doc.rect(15, y - 5, pageW - 30, 12, 'F');
      doc.setTextColor(133, 77, 14);
      doc.setFontSize(8.5);
      const exStr = 'Halaman Dikecualikan (tidak dihitung %): Hal. ' + REPORT_META.excluded.join(', ');
      doc.text(doc.splitTextToSize(exStr, pageW - 36), 18, y + 1);
    }
  }

  async function downloadFullAnnotatedPdf() {
    const btn = document.getElementById('btnDownloadFullPdf');
    if (!window.jspdf || !window.jspdf.jsPDF) {
      alert('Library jsPDF gagal dimuat. Pastikan koneksi internet aktif lalu coba lagi.');
      return;
    }

    const origLabel = btn.textContent;
    btn.disabled = true;

    try {
      const { jsPDF } = window.jspdf;
      const doc = new jsPDF({ unit: 'mm', format: 'a4', orientation: 'portrait' });

      // Page 1: Originality & AI Report Summary
      drawTurnitinSummaryPage(doc);

      @if($hasPdf)
      if (pdfDoc) {
        const total = pdfDoc.numPages;
        for (let p = 1; p <= total; p++) {
          btn.textContent = `Membuat PDF... Hal ${p}/${total}`;
          const page = await pdfDoc.getPage(p);
          const exportScale = 1.45;
          const viewport = page.getViewport({ scale: exportScale });

          const canvas = document.createElement('canvas');
          canvas.width = Math.floor(viewport.width);
          canvas.height = Math.floor(viewport.height);
          const ctx = canvas.getContext('2d');

          // Render white background + original PDF page
          ctx.fillStyle = '#ffffff';
          ctx.fillRect(0, 0, canvas.width, canvas.height);
          await page.render({ canvasContext: ctx, viewport }).promise;

          // Bake Red (Full AI) and Orange (AI Humanizer) highlights onto the page
          if (!EXCLUDED_PAGES.has(p)) {
            const textContent = await page.getTextContent();
            const lines = [];
            for (const item of textContent.items) {
              if (!item.str || !item.str.trim()) continue;
              const tx = pdfjsLib.Util.transform(viewport.transform, item.transform);
              const x = tx[4];
              const fontHeight = Math.hypot(tx[2], tx[3]) || (item.height * exportScale) || 12;
              const y = tx[5] - fontHeight * 0.85;
              const w = Math.max(4, item.width * exportScale);
              const h = fontHeight * 1.15;

              let line = lines.find(l => Math.abs(l.y - y) <= Math.max(4, fontHeight * 0.45));
              if (!line) {
                line = { y, items: [] };
                lines.push(line);
              }
              line.items.push({ str: item.str, x, y, w, h });
            }

            for (const line of lines) {
              line.items.sort((a, b) => a.x - b.x);
              const lineStr = line.items.map(i => i.str).join(' ');
              const kind = classifyPdfTextSpan(lineStr);
              if (kind === 'skip' || kind === 'none') continue;

              ctx.fillStyle = kind === 'full_ai'
                ? 'rgba(239, 68, 68, 0.36)'
                : 'rgba(249, 115, 22, 0.38)';
              for (const it of line.items) {
                ctx.fillRect(it.x - 1, it.y, it.w + 2, it.h);
              }
            }
          }

          const imgData = canvas.toDataURL('image/jpeg', 0.86);
          const orientation = viewport.width > viewport.height ? 'landscape' : 'portrait';
          doc.addPage('a4', orientation);
          const pw = doc.internal.pageSize.getWidth();
          const ph = doc.internal.pageSize.getHeight();
          const ratio = Math.min(pw / viewport.width, ph / viewport.height);
          const drawW = viewport.width * ratio;
          const drawH = viewport.height * ratio;
          doc.addImage(imgData, 'JPEG', (pw - drawW) / 2, (ph - drawH) / 2, drawW, drawH);
        }
      }
      @else
      // Non-PDF text scan: render highlighted text paragraphs cleanly onto A4 pages
      if (REPORT_META.type === 'text' && REPORT_META.paragraphs.length > 0) {
        btn.textContent = 'Membuat PDF Teks...';
        doc.addPage('a4', 'portrait');
        const pw = doc.internal.pageSize.getWidth();
        const ph = doc.internal.pageSize.getHeight();
        let y = 18;

        for (const para of REPORT_META.paragraphs) {
          doc.setFont('helvetica', 'normal');
          doc.setFontSize(9.5);
          const wrapped = doc.splitTextToSize(String(para.text || ''), pw - 30);
          const blockH = wrapped.length * 4.8 + 3;

          if (y + blockH > ph - 16) {
            doc.addPage('a4', 'portrait');
            y = 18;
          }

          if (para.level && para.level !== 'none') {
            if (para.source_id === 2) {
              doc.setFillColor(254, 215, 170); // Orange AI Humanizer
            } else {
              doc.setFillColor(254, 202, 202); // Red Full AI
            }
            doc.rect(14, y - 3.6, pw - 28, wrapped.length * 4.8 + 1.5, 'F');
          }

          doc.setTextColor(17, 24, 39);
          doc.text(wrapped, 15, y);
          y += blockH + 2;
        }
      }
      @endif

      const baseName = (REPORT_META.filename || REPORT_META.title || 'Laporan').replace(/\.[^.]+$/, '').replace(/[^A-Za-z0-9._ -]/g, '_');
      doc.save(`Hasil_Deteksi_AI_${baseName}.pdf`);
    } catch (err) {
      alert('Gagal membuat PDF: ' + err.message);
    } finally {
      btn.disabled = false;
      btn.textContent = origLabel;
    }
  }
</script>
@endpush
