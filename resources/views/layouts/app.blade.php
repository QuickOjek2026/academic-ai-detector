<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>@yield('title', 'AI Detector Studio — Turnitin-Style Report')</title>
  <style>
    :root {
      --bg: #f4f6f9;
      --surface: #ffffff;
      --text: #1e293b;
      --muted: #64748b;
      --border: #e2e8f0;
      --brand: #b91c1c;
      --brand-dark: #991b1b;
      --yellow-high: #fde047;
      --yellow-med: #fef9c3;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
      background: var(--bg);
      color: var(--text);
      line-height: 1.6;
    }
    .topbar {
      background: #0f172a;
      color: #ffffff;
      padding: 12px 24px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      flex-wrap: wrap;
    }
    .brand {
      display: flex;
      align-items: center;
      gap: 10px;
      text-decoration: none;
      color: #ffffff;
      font-weight: 800;
      font-size: 1.05rem;
      letter-spacing: -0.01em;
    }
    .brand-badge {
      background: #dc2626;
      color: #ffffff;
      padding: 3px 8px;
      border-radius: 6px;
      font-size: 0.78rem;
      font-weight: 800;
    }
    .nav-actions {
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 8px 15px;
      border-radius: 8px;
      font-size: 0.88rem;
      font-weight: 600;
      cursor: pointer;
      border: 1px solid transparent;
      text-decoration: none;
      transition: all 0.15s ease;
    }
    .btn-primary { background: #dc2626; color: #fff; }
    .btn-primary:hover { background: #b91c1c; }
    .btn-dark { background: #1e293b; color: #fff; border-color: #334155; }
    .btn-dark:hover { background: #334155; }
    .btn-outline { background: #fff; color: #1e293b; border-color: #cbd5e1; }
    .btn-outline:hover { background: #f8fafc; }
    .wrap {
      max-width: 1180px;
      margin: 24px auto;
      padding: 0 20px;
    }
    .alert {
      padding: 12px 16px;
      border-radius: 8px;
      margin-bottom: 16px;
      font-size: 0.9rem;
    }
    .alert-success { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
    .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    @media print {
      .topbar, .no-print { display: none !important; }
      body { background: #ffffff; }
      .wrap { max-width: 100%; margin: 0; padding: 0; }
    }
  </style>
  @stack('styles')
</head>
<body>
  <header class="topbar">
    <a href="{{ route('detector.index') }}" class="brand">
      <span class="brand-badge">AI</span>
      <span>Academic AI Detector Studio</span>
    </a>
    <div class="nav-actions">
      <a href="{{ route('detector.index') }}" class="btn btn-dark">Scan Baru</a>
      @yield('topbar-actions')
    </div>
  </header>

  <main class="wrap">
    @if(session('success'))
      <div class="alert alert-success no-print">{{ session('success') }}</div>
    @endif
    @if($errors->any())
      <div class="alert alert-error no-print">
        @foreach($errors->all() as $err)
          <div>{{ $err }}</div>
        @endforeach
      </div>
    @endif

    @yield('content')
  </main>

  @stack('scripts')
</body>
</html>
