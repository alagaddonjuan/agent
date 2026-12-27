<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $lead->business_name ?: $lead->name }} — Free Preview by {{ $tenant->name }}</title>
  <meta name="robots" content="noindex, nofollow">
  <link rel="icon" type="image/png" href="{{ asset('images/q4i-logo-color.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Instrument+Serif:ital@0;1&display=swap">
  <style>
    :root{--bg:#070A10;--card:#0D131F;--line:rgba(209,213,219,.13);--blue:#0878F8;--cyan:#22C7F8;--green:#10B981;--txt:#F8FAFC;--mute:#9CA3AF}
    *{box-sizing:border-box}
    body{margin:0;background:radial-gradient(900px 480px at 85% -10%,rgba(8,120,248,.18),transparent),radial-gradient(700px 420px at 10% 10%,rgba(109,94,247,.14),transparent),var(--bg);color:var(--txt);font-family:'Geist',system-ui,sans-serif;line-height:1.55}
    .wrap{max-width:980px;margin:0 auto;padding:24px 20px 64px}
    .nav{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:32px}
    .badge{display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:999px;font-size:12px;font-weight:600;background:rgba(16,185,129,.12);color:#34d399;border:1px solid rgba(16,185,129,.28)}
    .hero{background:var(--card);border:1px solid var(--line);border-radius:22px;padding:34px 28px;margin-bottom:22px}
    h1{font-size:clamp(28px,4.5vw,44px);line-height:1.08;margin:14px 0 12px;letter-spacing:-.025em}
    h1 em{font-family:'Instrument Serif',serif;font-weight:400;color:var(--cyan)}
    .lead-copy{color:var(--mute);font-size:16px;max-width:650px;margin:0 0 22px}
    .cta-row{display:flex;flex-wrap:wrap;gap:12px;align-items:center}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:13px 22px;border-radius:12px;font-weight:600;font-size:14.5px;text-decoration:none;transition:.15s ease}
    .btn-primary{background:linear-gradient(135deg,#0878F8,#6D5EF7);color:#fff;box-shadow:0 10px 28px rgba(8,120,248,.35)}
    .btn-wa{background:rgba(16,185,129,.14);color:#34d399;border:1px solid rgba(16,185,129,.32)}
    .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px;margin:20px 0 26px}
    .card{background:var(--card);border:1px solid var(--line);border-radius:18px;padding:18px}
    .thumb{height:140px;border-radius:12px;background:linear-gradient(135deg,#0B3A75,#111827);display:flex;align-items:center;justify-content:center;color:var(--cyan);font-size:12px;font-weight:600;overflow:hidden;margin-bottom:12px}
    .thumb img{width:100%;height:100%;object-fit:cover}
    .price{color:#34d399;font-weight:700;font-size:15px;margin:4px 0 10px}
    .trust{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;margin-top:20px}
    .trust div{padding:14px;border-radius:14px;background:rgba(255,255,255,.025);border:1px solid var(--line);font-size:13px;color:#D1D5DB}
    .trust b{display:block;color:#fff;margin-bottom:4px;font-size:13.5px}
    footer{margin-top:34px;text-align:center;font-size:12px;color:#6B7280}
  </style>
</head>
<body>
  @php
    $biz = $lead->business_name ?: $lead->name;
    $isEventio = $tenant->slug === 'eventio';
    $platform = $findings['platform'] ?? ($asset->source_platform ?: 'Instagram');
    $products = $findings['products'] ?? [];
    if (empty($products)) {
        $products = $isEventio
            ? [
                ['title' => 'Early Bird Access Pass', 'price' => 'NGN 10,000', 'image' => null],
                ['title' => 'Regular Entry Ticket', 'price' => 'NGN 20,000', 'image' => null],
                ['title' => 'VIP Table / Backstage', 'price' => 'NGN 75,000', 'image' => null],
              ]
            : [
                ['title' => 'Featured Bestseller', 'price' => 'Escrow Checkout Ready', 'image' => null],
                ['title' => 'Signature Collection', 'price' => 'Instant Link Checkout', 'image' => null],
                ['title' => 'Express Bundle Offer', 'price' => 'Auto-Dispatch Ready', 'image' => null],
              ];
    }
  @endphp

  <div class="wrap">
    <header class="nav">
      <div style="display:flex;align-items:center;gap:9px">
        <img src="{{ asset('images/q4i-logo-white-sm.png') }}" alt="Q4 International" style="height:26px;width:auto">
        <span style="color:var(--cyan);font-weight:600;font-size:14px">{{ $tenant->name }}</span>
      </div>
      <span class="badge">● Dedicated Preview · {{ $platform }}@if(!empty($findings['social_handle'])) ({{ $findings['social_handle'] }})@endif</span>
    </header>

    <section class="hero">
      <span class="badge" style="background:rgba(8,120,248,.14);color:#60a5fa;border-color:rgba(8,120,248,.32)">
        {{ $isEventio ? '₦0 Free Events · 5% Paid Tickets' : '₦0/mo · 1.5% Escrow Fee · ₦50 Flat Payout' }}
      </span>
      <h1>We built a dedicated <em>{{ $isEventio ? 'QR Ticket Page' : 'Escrow Storefront' }}</em> for {{ $biz }}</h1>
      <p class="lead-copy">
        @if($isEventio)
          Stop verifying fake bank transfer screenshots at your gate. Every buyer gets a unique signed QR ticket only after RexPay confirms cleared funds — with zero upfront setup cost.
        @else
          We noticed you sell on <strong>{{ $platform }}</strong>@if(!empty($findings['social_handle'])) (<strong>{{ $findings['social_handle'] }}</strong>)@endif. Here is a preview of your dedicated {{ $tenant->name }} storefront — zero upfront cost, just a <strong>1.5% escrow fee</strong> on completed sales.
        @endif
      </p>
      @if(!empty($findings['bio_summary']))
        <div style="margin:-8px 0 18px;padding:10px 14px;border-radius:12px;background:rgba(255,255,255,.03);border:1px solid var(--line);font-size:13px;color:#D1D5DB">
          <strong style="color:var(--cyan)">Public Profile Signal:</strong> {{ $findings['bio_summary'] }}
        </div>
      @endif
      <div class="cta-row">
        <a class="btn btn-primary" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'claim']) }}">Claim This Free Page Now →</a>
        <a class="btn btn-wa" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'whatsapp']) }}">Chat With Q4I on WhatsApp</a>
      </div>
    </section>

    <h2 style="font-size:18px;margin:26px 0 6px;letter-spacing:-.01em">Live Mockup · {{ $isEventio ? 'Ticket Tiers Preview' : 'Storefront Items Preview' }}</h2>
    <p style="margin:0 0 14px;color:var(--mute);font-size:13.5px">Customize titles, prices, and photos in under 60 seconds once you claim this free page.</p>

    <div class="grid">
      @foreach($products as $item)
        <div class="card">
          <div class="thumb">
            @if(!empty($item['image']))
              <img src="{{ $item['image'] }}" alt="{{ $item['title'] }}" loading="lazy">
            @else
              {{ $isEventio ? 'QR Pass · RexPay Verified' : 'Q4I Escrow Protected' }}
            @endif
          </div>
          <div style="font-weight:600;font-size:15px">{{ $item['title'] }}</div>
          <div class="price">{{ $item['price'] }}</div>
          <a class="btn btn-primary" style="width:100%;padding:9px 12px;font-size:13px" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'claim']) }}">
            {{ $isEventio ? 'Buy Verified QR Ticket' : 'Pay Safely via Escrow' }}
          </a>
        </div>
      @endforeach
    </div>

    <div class="trust">
      @if($isEventio)
        <div><b>1. Zero Fake Alerts</b>Signed QR passes issue strictly after cleared RexPay payment.</div>
        <div><b>2. Fast Checkout</b>Buyers pay by Bank Transfer, Card, or USSD from any phone.</div>
        <div><b>3. Direct Bank Payouts</b>Transparent 5% fee on paid tickets only — free events are ₦0.</div>
      @else
        <div><b>1. Locked Escrow Vault</b>Buyers pay upfront into CBN-regulated partner rails — zero fake alerts.</div>
        <div><b>2. Shipbubble Auto-Dispatch</b>Riders move only on funded orders — stop losing money on failed POD.</div>
        <div><b>3. 4-Digit PIN Release</b>Funds auto-release to your Nigerian bank within 24h (₦50 flat payout).</div>
      @endif
    </div>

    <footer>
      Prepared exclusively for {{ $biz }} by Q4 International Limited · Lagos &amp; Catonsville, MD · <a href="https://q4iltd.com" style="color:var(--cyan);text-decoration:none">q4iltd.com</a>
    </footer>
  </div>
</body>
</html>
