@extends('layouts.app')

@section('title', 'AI Detector Studio')

@push('styles')
<style>
  .tabs {
    display: flex;
    gap: 8px;
    margin-bottom: 18px;
    border-bottom: 2px solid #e2e8f0;
  }
  .tab-btn {
    padding: 11px 20px;
    border: none;
    background: transparent;
    font-size: 0.95rem;
    font-weight: 700;
    color: #64748b;
    cursor: pointer;
    border-bottom: 3px solid transparent;
    margin-bottom: -2px;
  }
  .tab-btn.active {
    color: #dc2626;
    border-bottom-color: #dc2626;
  }
  .panel { display: none; }
  .panel.active { display: block; }
  .card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 1px 4px rgba(15, 23, 42, 0.04);
    margin-bottom: 20px;
  }
  .form-group { margin-bottom: 16px; }
  label.field-label {
    display: block;
    font-weight: 700;
    font-size: 0.88rem;
    margin-bottom: 6px;
    color: #334155;
  }
  input[type="text"], textarea {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-family: inherit;
    font-size: 0.92rem;
  }
  textarea { min-height: 200px; resize: vertical; line-height: 1.65; }
  .dropzone {
    border: 2px dashed #cbd5e1;
    border-radius: 10px;
    padding: 24px;
    text-align: center;
    background: #f8fafc;
    cursor: pointer;
    transition: all 0.15s ease;
  }
  .dropzone:hover, .dropzone.dragover {
    border-color: #dc2626;
    background: #fef2f2;
  }
  .uploaded-file-card {
    display: none;
    margin-top: 12px;
    padding: 12px 16px;
    background: #f0fdf4;
    border: 1.5px solid #22c55e;
    border-radius: 10px;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
  }
  .uploaded-file-card.show { display: flex; }
  .file-left {
    display: flex;
    align-items: center;
    gap: 12px;
  }
  .file-ext-badge {
    background: #dc2626;
    color: #ffffff;
    font-weight: 800;
    font-size: 0.78rem;
    padding: 8px 10px;
    border-radius: 8px;
    letter-spacing: 0.04em;
    min-width: 52px;
    text-align: center;
  }
  .ready-pill {
    display: inline-block;
    background: #dcfce7;
    color: #166534;
    font-size: 0.74rem;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 999px;
    margin-left: 6px;
  }
  .engine-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #eff6ff;
    color: #1d4ed8;
    border: 1px solid #bfdbfe;
    padding: 5px 12px;
    border-radius: 999px;
    font-size: 0.8rem;
    font-weight: 700;
  }
  .history-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.9rem;
  }
  .history-table th, .history-table td {
    padding: 10px 12px;
    border-bottom: 1px solid #e2e8f0;
    text-align: left;
  }
  .history-table th { background: #f8fafc; color: #475569; font-weight: 700; }
  .score-chip {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 6px;
    font-weight: 800;
    font-size: 0.85rem;
  }
  .score-high { background: #fee2e2; color: #b91c1c; }
  .score-med { background: #fef3c7; color: #b45309; }
  .score-low { background: #dcfce7; color: #15803d; }

  .img-preview-box {
    display: none;
    margin-top: 14px;
    gap: 14px;
    align-items: center;
    flex-wrap: wrap;
    background: #f0fdf4;
    padding: 12px;
    border-radius: 10px;
    border: 1.5px solid #22c55e;
  }
  .img-preview-box img {
    max-height: 140px;
    border-radius: 8px;
    border: 1px solid #cbd5e1;
  }
  .modal-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    align-items: center;
    justify-content: center;
    z-index: 100;
    padding: 20px;
  }
  .modal-box {
    background: #fff;
    border-radius: 14px;
    max-width: 520px;
    width: 100%;
    padding: 24px;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.25);
  }
  .pill-ok {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #86efac;
  }
  .pill-warn {
    background: #fef3c7;
    color: #92400e;
    border: 1px solid #fde047;
  }
</style>
@endpush

@section('content')
  <div class="tabs">
    <button type="button" class="tab-btn active" onclick="switchTab('text', this)">Deteksi Teks &amp; Dokumen (PDF / DOCX / TXT)</button>
    <button type="button" class="tab-btn" onclick="switchTab('image', this)">Deteksi Gambar AI</button>
    <button type="button" class="tab-btn" onclick="switchTab('history', this)">Riwayat Laporan ({{ $history->count() }})</button>
  </div>

  <!-- TAB 1: TEXT & DOCUMENT -->
  <div id="panel-text" class="panel active">
    <div class="card">
      <form id="textScanForm" action="{{ route('detector.scan.text') }}" method="POST" enctype="multipart/form-data" onsubmit="const b=window.document.getElementById('btnScanText'); if(b){b.disabled=true; b.textContent='Sedang Menganalisis...';}">
        @csrf
        <div class="form-group">
          <label class="field-label">Judul Dokumen (Opsional)</label>
          <input type="text" name="title" id="docTitleInput" value="{{ old('title') }}" placeholder="Contoh: Laporan Akhir PT Kino Indonesia Tbk" />
        </div>

        <div class="form-group">
          <label class="field-label">Unggah File Dokumen (.pdf, .docx, .txt, .md — Maks. 15 MB)</label>
          <div id="docDropzone" class="dropzone" onclick="document.getElementById('docInput').click()">
            <input id="docInput" type="file" name="document" accept=".pdf,.docx,.txt,.md" style="display:none" onchange="handleDocFileSelected(this)" />
            <div style="font-size:1rem;font-weight:700;color:#0f172a;">Klik atau Seret (Drag &amp; Drop) File PDF / DOCX / TXT ke sini</div>
            <div style="font-size:0.82rem;color:#64748b;margin-top:4px;">File PDF yang diunggah akan langsung tampil di PDF View dengan stabilo kuning</div>
          </div>

          <!-- VISIBLE UPLOADED FILE CARD -->
          <div id="uploadedDocCard" class="uploaded-file-card">
            <div class="file-left">
              <div id="uploadedDocExt" class="file-ext-badge">PDF</div>
              <div>
                <div style="font-weight:700;color:#0f172a;font-size:0.95rem;">
                  <span id="uploadedDocName">-</span>
                  <span class="ready-pill">Siap Dianalisis</span>
                </div>
                <div id="uploadedDocMeta" style="font-size:0.8rem;color:#166534;margin-top:2px;">-</div>
              </div>
            </div>
            <button type="button" class="btn btn-outline" style="padding:6px 12px;font-size:0.8rem;color:#dc2626;border-color:#fca5a5;" onclick="clearDocFile()">
              Hapus / Ganti File
            </button>
          </div>
        </div>

        <div class="form-group">
          <label class="field-label">Kecualikan Halaman PDF (Opsional — Tidak Dihitung dalam Persentase)</label>
          <input type="text" name="excluded_pages" value="{{ old('excluded_pages') }}" placeholder="Contoh: 1,5,6 atau 1,4-7,10 atau 1-8,55-61" />
          <div style="font-size:0.78rem;color:#64748b;margin-top:4px;">
            Format: <code>1,5,6</code> (mengecualikan hal. 1, 5, 6) atau <code>1,4-7,10</code> (mengecualikan hal. 1, 4, 5, 6, 7, 10). Cocok untuk membuang Sampul, Daftar Isi, Daftar Pustaka, dan Lampiran.
          </div>
        </div>

        <div class="form-group">
          <label class="field-label">Atau Tempel Teks Langsung (Minimal 80 kata untuk akurasi optimal)</label>
          <textarea name="text" id="textPasteArea" placeholder="Tempelkan teks laporan akhir / skripsi Anda di sini...">{{ old('text') }}</textarea>
        </div>

        <button type="submit" id="btnScanText" class="btn btn-primary" style="padding:11px 24px;font-size:0.95rem;">
          Mulai Deteksi
        </button>
      </form>
    </div>
  </div>

  <!-- TAB 2: IMAGE AI DETECTOR -->
  <div id="panel-image" class="panel">
    <div class="card">
      <form id="imageScanForm" action="{{ route('detector.scan.image') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="ela_score" id="elaScoreInput" value="35" />
        <input type="hidden" name="noise_uniformity" id="noiseScoreInput" value="35" />
        <input type="hidden" name="ela_preview" id="elaPreviewInput" value="" />

        <div class="form-group">
          <label class="field-label">Judul Pemeriksaan Gambar (Opsional)</label>
          <input type="text" name="title" placeholder="Contoh: Cek Foto Produk / Ilustrasi Bab IV" />
        </div>

        <div class="form-group">
          <label class="field-label">Unggah Gambar (.jpg, .jpeg, .png, .webp — Maks. 10 MB)</label>
          <div class="dropzone" onclick="document.getElementById('imgInput').click()">
            <input id="imgInput" type="file" name="image" accept="image/jpeg,image/png,image/webp" required style="display:none" onchange="analyzeImageClientSide(this)" />
            <strong id="imgFileName">Klik untuk pilih file gambar (JPG / PNG / WEBP)</strong>
            <div style="font-size:0.82rem;color:#64748b;margin-top:4px;">
              Memindai EXIF/C2PA/PNG Chunk AI (Midjourney, DALL·E, Stable Diffusion, Firefly, Imagen) + Error Level Analysis (ELA)
            </div>
          </div>

          <div id="imgPreviewBox" class="img-preview-box">
            <div>
              <div style="font-size:0.75rem;font-weight:700;color:#166534;margin-bottom:4px;">Gambar Terpilih</div>
              <img id="origThumb" src="" alt="Preview" />
            </div>
            <div>
              <div style="font-size:0.75rem;font-weight:700;color:#166534;margin-bottom:4px;">ELA Forensik</div>
              <img id="elaThumb" src="" alt="ELA Preview" />
            </div>
            <div id="clientForensicSummary" style="font-size:0.84rem;color:#0f172a;"></div>
          </div>
        </div>

        <button type="submit" class="btn btn-primary" style="padding:11px 24px;font-size:0.95rem;">
          Mulai Deteksi
        </button>
      </form>
    </div>
  </div>

  <!-- TAB 3: HISTORY -->
  <div id="panel-history" class="panel">
    <div class="card">
      @if($history->isEmpty())
        <p style="color:#64748b;margin:0;">Belum ada riwayat pemeriksaan. Mulai dengan mengunggah dokumen atau gambar di tab sebelumnya.</p>
      @else
        <table class="history-table">
          <thead>
            <tr>
              <th>Tipe</th>
              <th>Dokumen / Gambar</th>
              <th>Skor AI</th>
              <th>Waktu</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach($history as $item)
              @php
                $cls = $item->overall_ai_score >= 55 ? 'score-high' : ($item->overall_ai_score >= 26 ? 'score-med' : 'score-low');
              @endphp
              <tr>
                <td><strong>{{ strtoupper($item->type) }}</strong></td>
                <td>
                  <strong>{{ $item->title }}</strong>
                  <div style="font-size:0.78rem;color:#64748b;">{{ $item->filename }}</div>
                </td>
                <td><span class="score-chip {{ $cls }}">{{ $item->overall_ai_score }}%</span></td>
                <td style="font-size:0.84rem;color:#64748b;">{{ $item->created_at->format('d M Y H:i') }}</td>
                <td style="display:flex;gap:8px;">
                  <a href="{{ route('detector.report', $item->uuid) }}" class="btn btn-outline" style="padding:5px 10px;font-size:0.82rem;">Buka Laporan</a>
                  <form action="{{ route('detector.destroy', $item->uuid) }}" method="POST" onsubmit="return confirm('Hapus laporan ini?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-outline" style="padding:5px 10px;font-size:0.82rem;color:#dc2626;">Hapus</button>
                  </form>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>
  </div>
@endsection

@push('scripts')
<script>
  function switchTab(name, btn) {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.panel').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('panel-' + name).classList.add('active');
  }

  function formatBytes(bytes) {
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
  }

  function handleDocFileSelected(input) {
    const file = input.files && input.files[0];
    const card = document.getElementById('uploadedDocCard');
    if (!file) {
      card.classList.remove('show');
      return;
    }

    const ext = (file.name.split('.').pop() || 'FILE').toUpperCase();
    document.getElementById('uploadedDocExt').textContent = ext;
    document.getElementById('uploadedDocName').textContent = file.name;
    document.getElementById('uploadedDocMeta').textContent =
      `Ukuran: ${formatBytes(file.size)} • File sudah terlampir, langsung klik "Mulai Deteksi".`;
    card.classList.add('show');

    const titleInput = document.getElementById('docTitleInput');
    if (titleInput && !titleInput.value.trim()) {
      titleInput.value = file.name.replace(/\.[^.]+$/, '');
    }
  }

  function clearDocFile() {
    const input = document.getElementById('docInput');
    input.value = '';
    document.getElementById('uploadedDocCard').classList.remove('show');
  }

  // Drag & Drop support on document dropzone
  const dz = document.getElementById('docDropzone');
  if (dz) {
    ['dragenter', 'dragover'].forEach(evt => {
      dz.addEventListener(evt, e => { e.preventDefault(); dz.classList.add('dragover'); });
    });
    ['dragleave', 'drop'].forEach(evt => {
      dz.addEventListener(evt, e => { e.preventDefault(); dz.classList.remove('dragover'); });
    });
    dz.addEventListener('drop', e => {
      const files = e.dataTransfer.files;
      if (files && files.length > 0) {
        const input = document.getElementById('docInput');
        input.files = files;
        handleDocFileSelected(input);
      }
    });
  }

  // Client-side Canvas Error Level Analysis (ELA) & Noise Uniformity for Images
  function analyzeImageClientSide(input) {
    const file = input.files[0];
    if (!file) return;
    document.getElementById('imgFileName').textContent = 'File dipilih: ' + file.name + ' (' + formatBytes(file.size) + ')';

    const reader = new FileReader();
    reader.onload = function(e) {
      const img = new Image();
      img.onload = function() {
        const maxDim = 360;
        const scale = Math.min(1, maxDim / Math.max(img.width, img.height));
        const w = Math.max(16, Math.round(img.width * scale));
        const h = Math.max(16, Math.round(img.height * scale));

        const c1 = document.createElement('canvas');
        c1.width = w; c1.height = h;
        const ctx1 = c1.getContext('2d');
        ctx1.drawImage(img, 0, 0, w, h);
        const origData = ctx1.getImageData(0, 0, w, h).data;

        const recompressedUrl = c1.toDataURL('image/jpeg', 0.78);
        const img2 = new Image();
        img2.onload = function() {
          const c2 = document.createElement('canvas');
          c2.width = w; c2.height = h;
          const ctx2 = c2.getContext('2d');
          ctx2.drawImage(img2, 0, 0, w, h);
          const compData = ctx2.getImageData(0, 0, w, h).data;

          const elaCanvas = document.createElement('canvas');
          elaCanvas.width = w; elaCanvas.height = h;
          const elaCtx = elaCanvas.getContext('2d');
          const elaImg = elaCtx.createImageData(w, h);

          let sumDiff = 0, sumSqDiff = 0, smoothPixels = 0;
          const totalPx = w * h;

          for (let i = 0; i < origData.length; i += 4) {
            const dr = Math.abs(origData[i] - compData[i]);
            const dg = Math.abs(origData[i + 1] - compData[i + 1]);
            const db = Math.abs(origData[i + 2] - compData[i + 2]);
            const avg = (dr + dg + db) / 3;
            sumDiff += avg;
            sumSqDiff += avg * avg;

            elaImg.data[i] = Math.min(255, dr * 12);
            elaImg.data[i + 1] = Math.min(255, dg * 10);
            elaImg.data[i + 2] = Math.min(255, db * 14);
            elaImg.data[i + 3] = 255;

            if (i >= 4 && Math.abs(origData[i] - origData[i - 4]) <= 3) smoothPixels++;
          }

          elaCtx.putImageData(elaImg, 0, 0);
          const elaDataUrl = elaCanvas.toDataURL('image/png');

          const meanDiff = sumDiff / totalPx;
          const stdDiff = Math.sqrt(Math.max(0, (sumSqDiff / totalPx) - meanDiff * meanDiff));
          const cvEla = meanDiff > 0 ? (stdDiff / meanDiff) : 1;

          const elaScore = Math.max(10, Math.min(92, Math.round((1.45 - Math.min(1.3, cvEla)) * 62)));
          const noiseUniformity = Math.max(10, Math.min(95, Math.round((smoothPixels / totalPx) * 95)));

          document.getElementById('elaScoreInput').value = elaScore;
          document.getElementById('noiseScoreInput').value = noiseUniformity;
          document.getElementById('elaPreviewInput').value = elaDataUrl;

          document.getElementById('origThumb').src = e.target.result;
          document.getElementById('elaThumb').src = elaDataUrl;
          document.getElementById('clientForensicSummary').innerHTML =
            `<strong>${file.name}</strong> <span class="ready-pill">Siap Dianalisis</span><br>` +
            `Dimensi: ${img.width} × ${img.height} px<br>` +
            `Skor Anomali ELA: <strong>${elaScore}%</strong> &bull; Noise: <strong>${noiseUniformity}%</strong>`;
          document.getElementById('imgPreviewBox').style.display = 'flex';
        };
        img2.src = recompressedUrl;
      };
      img.src = e.target.result;
    };
    reader.readAsDataURL(file);
  }
</script>
@endpush
