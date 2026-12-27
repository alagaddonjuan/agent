<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Conversion Audit — {{ $findings['domain'] ?? ($lead->business_name ?: $lead->name) }}</title>
  <meta name="robots" content="noindex, nofollow">
  <link rel="icon" type="image/png" href="{{ asset('images/q4i-logo-color.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Instrument+Serif:ital@0;1&display=swap">
  <style>
    :root{--bg:#070A10;--card:#0D131F;--line:rgba(209,213,219,.13);--blue:#0878F8;--cyan:#22C7F8;--green:#10B981;--amber:#F59E0B;--red:#EF4444;--txt:#F8FAFC;--mute:#9CA3AF}
    *{box-sizing:border-box}
    body{margin:0;background:radial-gradient(900px 460px at 85% -10%,rgba(239,68,68,.12),transparent),radial-gradient(700px 420px at 10% 10%,rgba(8,120,248,.16),transparent),var(--bg);color:var(--txt);font-family:'Geist',system-ui,sans-serif;line-height:1.55}
    .wrap{max-width:960px;margin:0 auto;padding:24px 20px 64px}
    .nav{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:32px}
    .hero{background:var(--card);border:1px solid var(--line);border-radius:22px;padding:30px 26px;margin-bottom:22px;display:flex;flex-wrap:wrap;gap:24px;align-items:center;justify-content:space-between}
    .score-ring{width:116px;height:116px;border-radius:50%;display:flex;flex-direction:column;align-items:center;justify-content:center;border:5px solid {{ ($asset->audit_score ?? 60) >= 75 ? '#10B981' : (($asset->audit_score ?? 60) >= 55 ? '#F59E0B' : '#EF4444') }};background:rgba(255,255,255,.02);flex-shrink:0}
    .score-ring b{font-size:32px;line-height:1}
    .score-ring span{font-size:11px;color:var(--mute);margin-top:4px}
    h1{font-size:clamp(25px,4vw,38px);line-height:1.1;margin:8px 0 10px;letter-spacing:-.025em}
    h1 em{font-family:'Instrument Serif',serif;font-weight:400;color:var(--cyan)}
    .lead-copy{color:var(--mute);font-size:15px;max-width:600px;margin:0 0 18px}
    .cta-row{display:flex;flex-wrap:wrap;gap:12px}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 20px;border-radius:12px;font-weight:600;font-size:14px;text-decoration:none}
    .btn-primary{background:linear-gradient(135deg,#0878F8,#6D5EF7);color:#fff;box-shadow:0 10px 28px rgba(8,120,248,.35)}
    .btn-wa{background:rgba(16,185,129,.14);color:#34d399;border:1px solid rgba(16,185,129,.32)}
    .gap{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:18px 20px;margin-bottom:12px}
    .pill{display:inline-block;font-size:10.5px;font-weight:700;padding:3px 9px;border-radius:999px;text-transform:uppercase;letter-spacing:.04em}
    .pill.high{background:rgba(239,68,68,.16);color:#f87171;border:1px solid rgba(239,68,68,.3)}
    .pill.medium{background:rgba(245,158,11,.16);color:#fbbf24;border:1px solid rgba(245,158,11,.3)}
    .fix{margin-top:10px;padding:10px 12px;border-radius:10px;background:rgba(16,185,129,.08);border:1px solid rgba(16,185,129,.2);font-size:13px;color:#a7f3d0}
    footer{margin-top:34px;text-align:center;font-size:12px;color:#6B7280}
  </style>
</head>
<body>
  @php
    $biz = $lead->business_name ?: $lead->name;
    $domain = $findings['domain'] ?: $biz;
    $gaps = $findings['gaps'] ?? [];
    $platform = $findings['platform'] ?? ($asset->source_platform ?: 'Website');
    $loadMs = $findings['load_ms'] ?? null;
  @endphp

  <div class="wrap">
    <header class="nav">
      <div style="display:flex;align-items:center;gap:9px">
        <img src="{{ asset('images/q4i-logo-white-sm.png') }}" alt="Q4 International" style="height:26px;width:auto">
        <span style="color:var(--cyan);font-weight:600;font-size:14px">Q4I Growth Audit</span>
      </div>
      <span style="font-size:12px;color:var(--mute)">Platform: <strong style="color:#fff">{{ $platform }}</strong>@if($loadMs) · {{ number_format($loadMs / 1000, 1) }}s fetch @endif</span>
    </header>

    <section class="hero">
      <div style="flex:1;min-width:260px">
        <span class="pill {{ count($gaps) >= 3 ? 'high' : 'medium' }}">{{ count($gaps) }} Conversion Gaps Flagged</span>
        <h1>{{ !empty($findings['is_social']) ? 'Social Selling Audit for' : 'Quick Audit for' }} <em>{{ !empty($findings['social_handle']) ? $findings['social_handle'] : $domain }}</em></h1>
        <p class="lead-copy">
          @if(!empty($findings['is_social']))
            We reviewed {{ $biz }} on {{ $platform }} and flagged key bio, checkout, and trust gaps likely costing you sales. Below is each finding plus the 60-second {{ $tenant->name }} fix (zero upfront cost).
          @else
            We scanned {{ $domain }} and flagged technical and checkout gaps likely costing you sales. Below is each finding plus the 60-second {{ $tenant->name }} fix (zero upfront cost).
          @endif
        </p>
        @if(!empty($findings['bio_summary']))
          <div style="margin:-6px 0 16px;padding:10px 14px;border-radius:12px;background:rgba(255,255,255,.03);border:1px solid var(--line);font-size:13px;color:#D1D5DB">
            <strong style="color:var(--cyan)">Public Profile Signal:</strong> {{ $findings['bio_summary'] }}
          </div>
        @endif
        <div class="cta-row">
          <a class="btn btn-primary" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'claim']) }}">Fix These Gaps Free With {{ $tenant->name }} →</a>
          <a class="btn btn-wa" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'whatsapp']) }}">Review Audit on WhatsApp</a>
        </div>
      </div>
      <div class="score-ring">
        <b>{{ $asset->audit_score ?? 60 }}</b>
        <span>/ 100 Score</span>
      </div>
    </section>

    <h2 style="font-size:18px;margin:22px 0 12px">Flagged Issues &amp; Instant Fixes</h2>
    @foreach($gaps as $g)
      <div class="gap">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:6px">
          <strong style="font-size:15.5px">{{ $g['title'] }}</strong>
          <span class="pill {{ ($g['severity'] ?? 'medium') === 'high' ? 'high' : 'medium' }}">{{ strtoupper($g['severity'] ?? 'medium') }}</span>
        </div>
        <div style="color:var(--mute);font-size:13.5px">{{ $g['detail'] }}</div>
        <div class="fix"><strong>Q4I Fix:</strong> {{ $g['q4i_fix'] }}</div>
      </div>
    @endforeach

    <footer>
      Prepared exclusively for {{ $biz }} by Q4 International Limited · Lagos &amp; Catonsville, MD · <a href="https://q4iltd.com" style="color:var(--cyan);text-decoration:none">q4iltd.com</a>
    </footer>
  </div>
</body>
</html>
