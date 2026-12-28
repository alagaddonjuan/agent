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
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700;800&family=Instrument+Serif:ital@0;1&family=JetBrains+Mono:wght@400;500;600;700&display=swap">
  <style>
    :root{
      --bg:#05080F;
      --surface:#0B111E;
      --surface-2:#0F172A;
      --line:rgba(148,163,184,.16);
      --line-strong:rgba(148,163,184,.28);
      --blue:#0878F8;
      --indigo:#5B5EF7;
      --cyan:#22C7F8;
      --green:#10B981;
      --amber:#F59E0B;
      --red:#EF4444;
      --txt:#F8FAFC;
      --mute:#94A3B8;
      --dim:#64748B;
      --mono:'JetBrains Mono',ui-monospace,monospace;
    }
    *{box-sizing:border-box}
    html{scroll-behavior:smooth}
    body{
      margin:0;
      min-height:100vh;
      color:var(--txt);
      font-family:'Geist',system-ui,-apple-system,sans-serif;
      line-height:1.55;
      -webkit-font-smoothing:antialiased;
      background-color:var(--bg);
      background-image:
        radial-gradient(980px 520px at 88% -8%, rgba(8,120,248,.20), transparent 62%),
        radial-gradient(760px 440px at 8% 6%, rgba(34,199,248,.11), transparent 60%),
        linear-gradient(rgba(148,163,184,.04) 1px, transparent 1px),
        linear-gradient(90deg, rgba(148,163,184,.04) 1px, transparent 1px);
      background-size:100% 100%, 100% 100%, 42px 42px, 42px 42px;
    }

    /* Sticky glass navigation bar */
    .topbar{
      position:sticky;
      top:0;
      z-index:40;
      backdrop-filter:blur(14px);
      -webkit-backdrop-filter:blur(14px);
      background:rgba(5,8,15,.78);
      border-bottom:1px solid var(--line);
    }
    .topbar-inner{
      max-width:1040px;
      margin:0 auto;
      padding:12px 20px;
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:14px;
      flex-wrap:wrap;
    }
    .brand{display:flex;align-items:center;gap:10px;text-decoration:none}
    .brand img{height:24px;width:auto;display:block}
    .brand-label{
      font-size:13.5px;
      font-weight:700;
      color:#fff;
      letter-spacing:-.01em;
      display:flex;
      align-items:center;
      gap:7px;
    }
    .brand-tag{
      font-family:var(--mono);
      font-size:10px;
      font-weight:600;
      text-transform:uppercase;
      letter-spacing:.08em;
      padding:2px 7px;
      border-radius:999px;
      color:var(--cyan);
      background:rgba(34,199,248,.1);
      border:1px solid rgba(34,199,248,.24);
    }
    .topbar-right{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
    .meta-pill{
      font-family:var(--mono);
      font-size:11.5px;
      color:var(--mute);
      background:rgba(15,23,42,.8);
      border:1px solid var(--line);
      padding:5px 11px;
      border-radius:999px;
      display:inline-flex;
      align-items:center;
      gap:6px;
    }
    .meta-pill strong{color:#E2E8F0;font-weight:600}
    .nav-cta{
      background:linear-gradient(135deg,var(--blue),var(--indigo));
      color:#fff;
      text-decoration:none;
      font-size:12.5px;
      font-weight:600;
      padding:7px 14px;
      border-radius:999px;
      box-shadow:0 6px 20px rgba(8,120,248,.35);
      transition:transform .16s ease, box-shadow .16s ease;
    }
    .nav-cta:hover{transform:translateY(-1px);box-shadow:0 10px 24px rgba(8,120,248,.48)}

    .wrap{max-width:1040px;margin:0 auto;padding:28px 20px 68px}

    /* Executive Hero Panel */
    .hero{
      position:relative;
      overflow:hidden;
      background:linear-gradient(155deg, rgba(15,23,42,.92) 0%, rgba(10,15,28,.96) 100%);
      border:1px solid var(--line-strong);
      border-radius:26px;
      padding:36px 34px;
      margin-bottom:20px;
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:34px;
      flex-wrap:wrap;
      box-shadow:0 28px 70px rgba(0,0,0,.48), inset 0 1px 0 rgba(255,255,255,.06);
    }
    .hero::before{
      content:'';
      position:absolute;
      inset:-1px -1px auto -1px;
      height:2px;
      background:linear-gradient(90deg, transparent, var(--cyan), var(--blue), var(--indigo), transparent);
      opacity:.85;
    }
    .hero-copy{flex:1;min-width:290px}
    .status-pill{
      display:inline-flex;
      align-items:center;
      gap:8px;
      font-family:var(--mono);
      font-size:11px;
      font-weight:700;
      letter-spacing:.07em;
      text-transform:uppercase;
      padding:5px 12px;
      border-radius:999px;
      margin-bottom:14px;
    }
    .status-pill.high{background:rgba(239,68,68,.13);color:#FCA5A5;border:1px solid rgba(239,68,68,.32)}
    .status-pill.medium{background:rgba(245,158,11,.13);color:#FCD34D;border:1px solid rgba(245,158,11,.32)}
    .pulse-dot{width:7px;height:7px;border-radius:50%;background:currentColor;box-shadow:0 0 10px currentColor;animation:pulse 2s infinite}
    @keyframes pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.45;transform:scale(.85)}}

    h1{
      font-size:clamp(28px,4.1vw,44px);
      font-weight:800;
      line-height:1.08;
      margin:0 0 14px;
      letter-spacing:-.03em;
      color:#fff;
    }
    h1 em{
      font-family:'Instrument Serif',serif;
      font-weight:400;
      font-style:italic;
      background:linear-gradient(120deg,#7DD3FC,#22C7F8 45%,#60A5FA);
      -webkit-background-clip:text;
      background-clip:text;
      color:transparent;
      word-break:break-word;
    }
    .lead-copy{color:var(--mute);font-size:15.5px;max-width:560px;margin:0 0 22px;line-height:1.6}
    .signal-box{
      margin:-6px 0 22px;
      padding:12px 15px;
      border-radius:14px;
      background:rgba(34,199,248,.06);
      border:1px solid rgba(34,199,248,.2);
      font-size:13.5px;
      color:#CBD5E1;
      display:flex;
      gap:10px;
      align-items:flex-start;
    }
    .signal-box strong{color:var(--cyan);white-space:nowrap}

    .cta-row{display:flex;flex-wrap:wrap;gap:12px}
    .btn{
      display:inline-flex;
      align-items:center;
      justify-content:center;
      gap:8px;
      padding:13px 22px;
      border-radius:13px;
      font-weight:600;
      font-size:14px;
      text-decoration:none;
      transition:transform .16s ease, box-shadow .16s ease, background .16s ease;
    }
    .btn:hover{transform:translateY(-1px)}
    .btn-primary{
      background:linear-gradient(135deg,var(--blue),var(--indigo));
      color:#fff;
      box-shadow:0 12px 30px rgba(8,120,248,.38), inset 0 1px 0 rgba(255,255,255,.2);
    }
    .btn-primary:hover{box-shadow:0 16px 36px rgba(8,120,248,.52)}
    .btn-wa{
      background:rgba(16,185,129,.12);
      color:#6EE7B7;
      border:1px solid rgba(16,185,129,.34);
    }
    .btn-wa:hover{background:rgba(16,185,129,.2)}

    /* True SVG Radial Gauge Card */
    .gauge-panel{
      width:248px;
      flex-shrink:0;
      background:rgba(5,8,15,.62);
      border:1px solid var(--line);
      border-radius:20px;
      padding:20px 18px 18px;
      text-align:center;
      box-shadow:inset 0 1px 0 rgba(255,255,255,.04);
    }
    .gauge-wrap{
      position:relative;
      width:142px;
      height:142px;
      margin:0 auto 12px;
    }
    .gauge-wrap svg{width:142px;height:142px;transform:rotate(-90deg);overflow:visible}
    .gauge-center{
      position:absolute;
      inset:0;
      display:flex;
      flex-direction:column;
      align-items:center;
      justify-content:center;
    }
    .gauge-score{
      font-size:40px;
      font-weight:800;
      line-height:1;
      letter-spacing:-.04em;
      font-variant-numeric:tabular-nums;
      color:#fff;
    }
    .gauge-denom{
      font-family:var(--mono);
      font-size:11px;
      color:var(--mute);
      margin-top:4px;
    }
    .verdict-chip{
      display:inline-flex;
      align-items:center;
      gap:6px;
      font-family:var(--mono);
      font-size:10.5px;
      font-weight:700;
      letter-spacing:.08em;
      text-transform:uppercase;
      padding:4px 10px;
      border-radius:999px;
      margin-bottom:14px;
    }
    .proj-bar{
      text-align:left;
      padding-top:12px;
      border-top:1px solid var(--line);
      font-size:11.5px;
    }
    .proj-row{display:flex;align-items:center;justify-content:space-between;color:var(--mute);margin-bottom:6px;font-family:var(--mono)}
    .proj-row strong{color:#34D399}
    .bar-track{height:6px;border-radius:999px;background:rgba(148,163,184,.14);overflow:hidden;position:relative}
    .bar-fill{height:100%;border-radius:999px;position:absolute;left:0;top:0}

    /* 3-Card Diagnostic Telemetry Strip */
    .telemetry-grid{
      display:grid;
      grid-template-columns:repeat(3,1fr);
      gap:14px;
      margin-bottom:30px;
    }
    .t-card{
      background:rgba(11,17,30,.88);
      border:1px solid var(--line);
      border-radius:18px;
      padding:18px 20px;
      box-shadow:0 12px 30px rgba(0,0,0,.22);
    }
    .t-label{
      font-family:var(--mono);
      font-size:10.5px;
      font-weight:600;
      letter-spacing:.08em;
      text-transform:uppercase;
      color:var(--dim);
      margin-bottom:8px;
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:8px;
    }
    .t-val{
      font-size:26px;
      font-weight:800;
      letter-spacing:-.03em;
      color:#fff;
      line-height:1.15;
      font-variant-numeric:tabular-nums;
      margin-bottom:8px;
      display:flex;
      align-items:baseline;
      gap:6px;
    }
    .t-sub{font-size:12px;color:var(--mute);font-weight:500}
    .t-pills{display:flex;gap:8px;flex-wrap:wrap;margin-top:6px}
    .mini-pill{
      font-family:var(--mono);
      font-size:11px;
      font-weight:700;
      padding:4px 10px;
      border-radius:8px;
      display:inline-flex;
      align-items:center;
      gap:5px;
    }
    .mini-pill.red{background:rgba(239,68,68,.13);color:#FCA5A5;border:1px solid rgba(239,68,68,.28)}
    .mini-pill.amber{background:rgba(245,158,11,.13);color:#FCD34D;border:1px solid rgba(245,158,11,.28)}
    .mini-pill.green{background:rgba(16,185,129,.13);color:#6EE7B7;border:1px solid rgba(16,185,129,.28)}

    /* Section Header */
    .sec-hd{
      display:flex;
      align-items:baseline;
      justify-content:space-between;
      gap:12px;
      flex-wrap:wrap;
      margin:6px 0 14px;
    }
    .sec-hd h2{font-size:20px;font-weight:700;margin:0;letter-spacing:-.02em}
    .sec-hd span{font-family:var(--mono);font-size:11.5px;color:var(--dim)}

    /* Upgraded Problem vs. Fix Cards */
    .gap-list{display:flex;flex-direction:column;gap:14px;margin-bottom:32px}
    .gap{
      position:relative;
      background:linear-gradient(180deg, rgba(13,20,35,.94), rgba(10,15,28,.96));
      border:1px solid var(--line);
      border-left-width:4px;
      border-radius:18px;
      padding:20px 22px;
      transition:border-color .16s ease, transform .16s ease;
    }
    .gap:hover{transform:translateY(-1px);border-color:var(--line-strong)}
    .gap.sev-high{border-left-color:var(--red)}
    .gap.sev-medium{border-left-color:var(--amber)}
    .gap-hd{
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:12px;
      flex-wrap:wrap;
      margin-bottom:14px;
    }
    .gap-title-wrap{display:flex;align-items:center;gap:12px;min-width:0}
    .gap-idx{
      font-family:var(--mono);
      font-size:11.5px;
      font-weight:700;
      color:var(--cyan);
      background:rgba(34,199,248,.09);
      border:1px solid rgba(34,199,248,.22);
      border-radius:8px;
      padding:4px 8px;
      flex-shrink:0;
    }
    .gap-title{font-size:16px;font-weight:700;color:#fff;letter-spacing:-.01em}
    .pill{
      display:inline-flex;
      align-items:center;
      gap:5px;
      font-family:var(--mono);
      font-size:10.5px;
      font-weight:700;
      padding:4px 10px;
      border-radius:999px;
      text-transform:uppercase;
      letter-spacing:.06em;
      flex-shrink:0;
    }
    .pill.high{background:rgba(239,68,68,.14);color:#FCA5A5;border:1px solid rgba(239,68,68,.32)}
    .pill.medium{background:rgba(245,158,11,.14);color:#FCD34D;border:1px solid rgba(245,158,11,.32)}
    .gap-cols{
      display:grid;
      grid-template-columns:1fr 1.08fr;
      gap:14px;
      align-items:stretch;
    }
    .gap-col{
      border-radius:12px;
      padding:13px 15px;
      font-size:13.5px;
      line-height:1.55;
    }
    .gap-col.leak{
      background:rgba(255,255,255,.025);
      border:1px solid rgba(148,163,184,.12);
      color:#CBD5E1;
    }
    .gap-col.fix{
      background:rgba(16,185,129,.08);
      border:1px solid rgba(16,185,129,.24);
      color:#D1FAE5;
    }
    .col-eyebrow{
      font-family:var(--mono);
      font-size:10px;
      font-weight:700;
      letter-spacing:.08em;
      text-transform:uppercase;
      margin-bottom:6px;
      display:flex;
      align-items:center;
      gap:6px;
    }
    .gap-col.leak .col-eyebrow{color:#F87171}
    .gap-col.fix .col-eyebrow{color:#34D399}

    /* Before vs After Comparison */
    .compare-grid{
      display:grid;
      grid-template-columns:1fr 1fr;
      gap:16px;
      margin-bottom:26px;
    }
    .cmp-card{
      border-radius:20px;
      padding:22px 24px;
      border:1px solid var(--line);
    }
    .cmp-card.before{background:rgba(15,23,42,.62)}
    .cmp-card.after{
      background:linear-gradient(155deg, rgba(8,120,248,.16), rgba(16,185,129,.10));
      border-color:rgba(34,199,248,.34);
      box-shadow:0 16px 40px rgba(8,120,248,.14);
    }
    .cmp-hd{
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:10px;
      margin-bottom:14px;
    }
    .cmp-hd h3{margin:0;font-size:16px;font-weight:700;color:#fff}
    .cmp-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:10px}
    .cmp-list li{display:flex;align-items:flex-start;gap:10px;font-size:13.5px;color:#CBD5E1;line-height:1.45}
    .cmp-card.before .cmp-ico{color:#F87171;font-weight:700;flex-shrink:0;margin-top:1px}
    .cmp-card.after .cmp-ico{color:#34D399;font-weight:700;flex-shrink:0;margin-top:1px}

    /* Final Conversion Strip */
    .final-cta{
      background:linear-gradient(135deg, rgba(8,120,248,.18), rgba(91,94,247,.16) 55%, rgba(16,185,129,.12));
      border:1px solid rgba(56,189,248,.3);
      border-radius:22px;
      padding:26px 28px;
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:20px;
      flex-wrap:wrap;
      box-shadow:0 20px 50px rgba(0,0,0,.35);
    }
    .final-cta h2{margin:0 0 6px;font-size:21px;font-weight:800;letter-spacing:-.02em;color:#fff}
    .final-cta p{margin:0;color:#CBD5E1;font-size:14px;max-width:520px}

    footer{
      margin-top:34px;
      padding-top:20px;
      border-top:1px solid var(--line);
      text-align:center;
      font-size:12.5px;
      color:var(--dim);
    }
    footer a{color:var(--cyan);text-decoration:none}

    @media (max-width:860px){
      .telemetry-grid{grid-template-columns:1fr}
      .gap-cols{grid-template-columns:1fr}
      .compare-grid{grid-template-columns:1fr}
      .gauge-panel{width:100%}
    }
    @media (max-width:560px){
      .hero{padding:24px 20px}
      .btn{width:100%}
    }
  </style>
</head>
<body>
  @php
    $biz = $lead->business_name ?: $lead->name;
    $domain = $findings['domain'] ?: $biz;
    $displayTarget = !empty($findings['social_handle']) ? $findings['social_handle'] : $domain;
    $gaps = $findings['gaps'] ?? [];
    $platform = $findings['platform'] ?? ($asset->source_platform ?: 'Website');
    $loadMs = $findings['load_ms'] ?? null;
    $isSocial = !empty($findings['is_social']);
    $isEventio = $tenant->slug === 'eventio';

    $score = max(0, min(100, (int) ($asset->audit_score ?? 60)));
    $circumference = 2 * pi() * 54; // 339.29
    $dashOffset = round($circumference * (1 - ($score / 100)), 2);

    if ($score >= 75) {
        $scoreColor = '#10B981';
        $verdictLabel = 'Strong Base';
        $verdictBg = 'rgba(16,185,129,.14)';
        $verdictBorder = 'rgba(16,185,129,.34)';
        $verdictText = '#6EE7B7';
    } elseif ($score >= 55) {
        $scoreColor = '#F59E0B';
        $verdictLabel = 'Needs Attention';
        $verdictBg = 'rgba(245,158,11,.14)';
        $verdictBorder = 'rgba(245,158,11,.34)';
        $verdictText = '#FCD34D';
    } else {
        $scoreColor = '#EF4444';
        $verdictLabel = 'Critical Leaks';
        $verdictBg = 'rgba(239,68,68,.14)';
        $verdictBorder = 'rgba(239,68,68,.34)';
        $verdictText = '#FCA5A5';
    }

    $highCount = count(array_filter($gaps, fn ($g) => strtolower((string) ($g['severity'] ?? 'medium')) === 'high'));
    $medCount = count($gaps) - $highCount;

    // Derive crisp telemetry scores from real audit findings
    $checkoutScore = 92;
    foreach ($gaps as $g) {
        $t = strtolower((string) ($g['title'] ?? ''));
        if (str_contains($t, 'https') || str_contains($t, 'checkout') || str_contains($t, 'escrow') || str_contains($t, 'fake') || str_contains($t, 'ticket') || str_contains($t, 'dm')) {
            $checkoutScore -= 18;
        } elseif (str_contains($t, 'whatsapp')) {
            $checkoutScore -= 10;
        }
    }
    $checkoutScore = max(22, min(92, $checkoutScore));
    $checkoutColor = $checkoutScore >= 75 ? '#10B981' : ($checkoutScore >= 50 ? '#F59E0B' : '#EF4444');

    if ($loadMs !== null && $loadMs > 0) {
        $speedDisplay = number_format($loadMs / 1000, 1) . 's';
        if ($loadMs <= 1200) {
            $speedPct = 92; $speedColor = '#10B981'; $speedBadge = 'Fast';
        } elseif ($loadMs <= 2500) {
            $speedPct = 66; $speedColor = '#F59E0B'; $speedBadge = 'Moderate';
        } elseif ($loadMs <= 5000) {
            $speedPct = 38; $speedColor = '#EF4444'; $speedBadge = 'Slow';
        } else {
            $speedPct = 18; $speedColor = '#EF4444'; $speedBadge = 'Very Slow';
        }
    } elseif ($isSocial) {
        $speedDisplay = 'Social Bio';
        $speedPct = 52; $speedColor = '#F59E0B'; $speedBadge = 'Profile Audit';
    } else {
        $speedDisplay = 'Unreachable';
        $speedPct = 15; $speedColor = '#EF4444'; $speedBadge = 'Timed Out';
    }
  @endphp

  <header class="topbar">
    <div class="topbar-inner">
      <a class="brand" href="https://q4iltd.com" target="_blank" rel="noopener">
        <img src="{{ asset('images/q4i-logo-white-sm.png') }}" alt="Q4 International">
        <span class="brand-label">Q4I Growth <span class="brand-tag">Audit</span></span>
      </a>
      <div class="topbar-right">
        @if(!empty($isTeamPreview))
          <span class="meta-pill" style="background:rgba(245,158,11,.14);color:#FCD34D;border-color:rgba(245,158,11,.35);font-weight:600">
            Admin Preview · Not Tracked
          </span>
        @endif
        <span class="meta-pill">
          Platform: <strong>{{ $platform }}</strong>
          @if($loadMs)· {{ number_format($loadMs / 1000, 1) }}s fetch @endif
        </span>
        <a class="nav-cta" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'claim']) }}">Fix Free →</a>
      </div>
    </div>
  </header>

  <main class="wrap">
    <!-- Executive Hero & Radial Readiness Gauge -->
    <section class="hero">
      <div class="hero-copy">
        <span class="status-pill {{ $highCount >= 2 ? 'high' : 'medium' }}">
          <span class="pulse-dot"></span>
          {{ count($gaps) }} Conversion {{ count($gaps) === 1 ? 'Gap' : 'Gaps' }} Flagged
        </span>
        <h1>{{ $isSocial ? 'Social Selling Audit for' : 'Quick Audit for' }} <em>{{ $displayTarget }}</em></h1>
        <p class="lead-copy">
          @if($isSocial)
            We reviewed {{ $biz }} on {{ $platform }} and flagged key bio, checkout, and trust gaps likely costing you sales. Below is each finding paired with the 60-second {{ $tenant->name }} fix (zero upfront cost).
          @else
            We scanned {{ $domain }} and flagged technical and checkout gaps likely costing you sales. Below is each finding paired with the 60-second {{ $tenant->name }} fix (zero upfront cost).
          @endif
        </p>
        @if(!empty($findings['bio_summary']))
          <div class="signal-box">
            <strong>Public Signal</strong>
            <span>{{ $findings['bio_summary'] }}</span>
          </div>
        @endif
        <div class="cta-row">
          <a class="btn btn-primary" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'claim']) }}">
            Fix These Gaps Free With {{ $tenant->name }} →
          </a>
          <a class="btn btn-wa" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'whatsapp']) }}">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.52 3.48A11.86 11.86 0 0 0 12.06 0C5.5 0 .16 5.34.16 11.9c0 2.1.55 4.14 1.6 5.95L0 24l6.3-1.65a11.86 11.86 0 0 0 5.76 1.47h.01c6.55 0 11.9-5.34 11.9-11.9 0-3.18-1.24-6.17-3.45-8.44ZM12.06 21.8h-.01a9.86 9.86 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.87 9.87 0 0 1-1.51-5.27c0-5.45 4.44-9.89 9.9-9.89 2.64 0 5.13 1.03 7 2.9a9.83 9.83 0 0 1 2.9 7c0 5.46-4.44 9.9-9.9 9.9Z"/></svg>
            Review Audit on WhatsApp
          </a>
        </div>
      </div>

      <aside class="gauge-panel" aria-label="Conversion readiness score">
        <div class="gauge-wrap">
          <svg viewBox="0 0 124 124" role="img" aria-label="Score {{ $score }} out of 100">
            <circle cx="62" cy="62" r="54" fill="none" stroke="rgba(148,163,184,.16)" stroke-width="9" />
            <circle
              cx="62" cy="62" r="54" fill="none"
              stroke="{{ $scoreColor }}"
              stroke-width="9"
              stroke-linecap="round"
              stroke-dasharray="{{ round($circumference, 2) }}"
              stroke-dashoffset="{{ $dashOffset }}"
              style="filter:drop-shadow(0 0 10px {{ $scoreColor }})"
            />
          </svg>
          <div class="gauge-center">
            <span class="gauge-score">{{ $score }}</span>
            <span class="gauge-denom">/ 100 SCORE</span>
          </div>
        </div>
        <span class="verdict-chip" style="background:{{ $verdictBg }};border:1px solid {{ $verdictBorder }};color:{{ $verdictText }}">
          {{ $verdictLabel }}
        </span>
        <div class="proj-bar">
          <div class="proj-row">
            <span>Now {{ $score }}</span>
            <strong>With Q4I 95+</strong>
          </div>
          <div class="bar-track">
            <div class="bar-fill" style="width:95%;background:linear-gradient(90deg, rgba(16,185,129,.25), rgba(16,185,129,.55))"></div>
            <div class="bar-fill" style="width:{{ $score }}%;background:{{ $scoreColor }}"></div>
          </div>
        </div>
      </aside>
    </section>

    <!-- 3-Card Diagnostic Telemetry Strip -->
    <section class="telemetry-grid" aria-label="Diagnostic summary">
      <div class="t-card">
        <div class="t-label">
          <span>Checkout &amp; Trust</span>
          <span style="color:{{ $checkoutColor }}">{{ $checkoutScore }}/100</span>
        </div>
        <div class="t-val">{{ $checkoutScore }}% <span class="t-sub">readiness</span></div>
        <div class="bar-track">
          <div class="bar-fill" style="width:{{ $checkoutScore }}%;background:{{ $checkoutColor }}"></div>
        </div>
      </div>

      <div class="t-card">
        <div class="t-label">
          <span>Speed &amp; Mobile</span>
          <span style="color:{{ $speedColor }}">{{ $speedBadge }}</span>
        </div>
        <div class="t-val">{{ $speedDisplay }} <span class="t-sub">{{ $loadMs ? 'response' : 'status' }}</span></div>
        <div class="bar-track">
          <div class="bar-fill" style="width:{{ $speedPct }}%;background:{{ $speedColor }}"></div>
        </div>
      </div>

      <div class="t-card">
        <div class="t-label">
          <span>Priority Breakdown</span>
          <span style="color:var(--mute)">{{ count($gaps) }} total</span>
        </div>
        <div class="t-pills">
          <span class="mini-pill red">{{ $highCount }} High</span>
          <span class="mini-pill amber">{{ $medCount }} Medium</span>
          <span class="mini-pill green">All Fixable</span>
        </div>
      </div>
    </section>

    <!-- Flagged Issues & Instant Fixes -->
    <div class="sec-hd">
      <h2>Flagged Issues &amp; Instant Fixes</h2>
      <span>Sorted by conversion impact · {{ count($gaps) }} diagnostic items</span>
    </div>

    <div class="gap-list">
      @foreach($gaps as $idx => $g)
        @php
          $sev = strtolower((string) ($g['severity'] ?? 'medium')) === 'high' ? 'high' : 'medium';
        @endphp
        <article class="gap sev-{{ $sev }}">
          <div class="gap-hd">
            <div class="gap-title-wrap">
              <span class="gap-idx">{{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}</span>
              <strong class="gap-title">{{ $g['title'] }}</strong>
            </div>
            <span class="pill {{ $sev }}">{{ strtoupper($sev) }}</span>
          </div>
          <div class="gap-cols">
            <div class="gap-col leak">
              <div class="col-eyebrow">Revenue Leak</div>
              {{ $g['detail'] }}
            </div>
            <div class="gap-col fix">
              <div class="col-eyebrow">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                Q4I Fix
              </div>
              {{ $g['q4i_fix'] }}
            </div>
          </div>
        </article>
      @endforeach
    </div>

    <!-- Before vs After Comparison -->
    <div class="sec-hd">
      <h2>Before vs. After Upgrading</h2>
      <span>Projected funnel transformation</span>
    </div>

    <section class="compare-grid">
      <div class="cmp-card before">
        <div class="cmp-hd">
          <h3>Current Funnel</h3>
          <span class="pill high">{{ $score }}/100</span>
        </div>
        <ul class="cmp-list">
          @if($isEventio)
            <li><span class="cmp-ico">✕</span><span>Manual transfer screenshots slow gate check-ins &amp; invite fraud.</span></li>
            <li><span class="cmp-ico">✕</span><span>Attendees drop off asking for prices and account details in DMs.</span></li>
            <li><span class="cmp-ico">✕</span><span>No automated guest list, QR verification, or live sales dashboard.</span></li>
          @else
            <li><span class="cmp-ico">✕</span><span>Shoppers abandon slow, unencrypted, or broken mobile links.</span></li>
            <li><span class="cmp-ico">✕</span><span>"DM for price" friction &amp; fake transfer screenshot exposure.</span></li>
            <li><span class="cmp-ico">✕</span><span>Rejected pay-on-delivery orders drain rider and dispatch margins.</span></li>
          @endif
        </ul>
      </div>

      <div class="cmp-card after">
        <div class="cmp-hd">
          <h3>With {{ $tenant->name }} <span style="font-weight:500;color:var(--mute);font-size:13px">(Live in 60s)</span></h3>
          <span class="mini-pill green">95+/100</span>
        </div>
        <ul class="cmp-list">
          @if($isEventio)
            <li><span class="cmp-ico">✓</span><span>Instant signed QR tickets issued strictly after RexPay confirms payment.</span></li>
            <li><span class="cmp-ico">✓</span><span>Self-serve Bank Transfer, Card &amp; USSD checkout (₦0 free, 5% paid).</span></li>
            <li><span class="cmp-ico">✓</span><span>Fast gate scanning and transparent bank payouts straight to you.</span></li>
          @else
            <li><span class="cmp-ico">✓</span><span>SSL-secured, mobile-first storefront engineered for instant loading.</span></li>
            <li><span class="cmp-ico">✓</span><span>Escrow Vault checkout (₦0/mo, 1.5% fee only on completed sales).</span></li>
            <li><span class="cmp-ico">✓</span><span>Local &amp; Worldwide Delivery with 4-digit PIN release &amp; ₦50 bank payout.</span></li>
          @endif
        </ul>
      </div>
    </section>

    <!-- Final CTA Banner -->
    <section class="final-cta">
      <div>
        <h2>Ready to upgrade {{ $displayTarget }} to a 95+ funnel?</h2>
        <p>Launch your free {{ $tenant->name }} page in under 60 seconds — zero upfront fee, and our team can import your setup directly on WhatsApp.</p>
      </div>
      <div class="cta-row">
        <a class="btn btn-primary" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'claim']) }}">Launch Free Fix Now →</a>
        <a class="btn btn-wa" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'whatsapp']) }}">Chat on WhatsApp</a>
      </div>
    </section>

    <footer>
      Prepared exclusively for {{ $biz }} by Q4 International Limited · Lagos &amp; Catonsville, MD · <a href="https://q4iltd.com" target="_blank" rel="noopener">q4iltd.com</a>
    </footer>
  </main>
</body>
</html>
