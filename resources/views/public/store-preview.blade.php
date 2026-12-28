<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $lead->business_name ?: $lead->name }} — {{ $tenant->name }} Storefront</title>
  <meta name="robots" content="noindex, nofollow">
  <link rel="icon" type="image/png" href="{{ asset('images/q4i-logo-color.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
  <style>
    :root{--blue-deep:#073380;--blue-mid:#0A54C2;--blue:#0878F8;--green:#22C55E;--green-dark:#16A34A;--bg:#F4F6FA;--card:#FFFFFF;--border:#E5E7EB;--ink:#0F172A;--mute:#64748B}
    *{box-sizing:border-box}
    body{margin:0;background:var(--bg);color:var(--ink);font-family:'Inter',system-ui,-apple-system,sans-serif;line-height:1.5;-webkit-font-smoothing:antialiased}

    /* Slim dark preview strip so the prospect immediately knows this is a FREE preview built for them */
    .preview-bar{background:#070A10;color:#E2E8F0;font-size:12.5px;padding:9px 18px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;position:sticky;top:0;z-index:50;border-bottom:1px solid rgba(255,255,255,.08)}
    .preview-bar-left{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
    .preview-bar-cta{background:var(--blue);color:#fff;text-decoration:none;font-weight:600;font-size:12px;padding:6px 14px;border-radius:999px;white-space:nowrap}
    .preview-bar-cta:hover{background:#0663d1}

    /* Authentic pay.q4iltd.com/store/{slug} Royal Blue hero banner */
    .store-hero{background:linear-gradient(115deg,#073380 0%,#0A54C2 55%,#0878F8 100%);color:#fff;padding:42px 20px 44px}
    .wrap{max-width:1160px;margin:0 auto}
    .hero-inner{display:flex;align-items:flex-start;justify-content:space-between;gap:28px;flex-wrap:wrap}
    .hero-left{display:flex;gap:22px;align-items:flex-start;flex:1;min-width:280px}
    .logo-tile{width:88px;height:88px;border-radius:20px;background:#fff;box-shadow:0 12px 30px rgba(7,51,128,.35);display:flex;align-items:center;justify-content:center;overflow:hidden;flex-shrink:0;padding:8px}
    .logo-tile img{max-width:100%;max-height:100%;object-fit:contain;display:block}
    .logo-initials{font-size:24px;font-weight:800;color:#0F172A;letter-spacing:-.04em}
    .store-name{font-size:clamp(26px,3.6vw,38px);font-weight:800;margin:0 0 8px;letter-spacing:-.025em;line-height:1.12}
    .store-desc{margin:0 0 10px;color:rgba(255,255,255,.88);font-size:15px;max-width:540px}
    .store-loc{font-size:13.5px;color:rgba(255,255,255,.85);margin-bottom:18px;display:flex;align-items:center;gap:6px;flex-wrap:wrap}

    .stat-row{display:flex;gap:12px;flex-wrap:wrap}
    .stat-pill{background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.18);backdrop-filter:blur(8px);border-radius:14px;padding:12px 20px;min-width:118px;text-align:center}
    .stat-pill b{display:block;font-size:20px;font-weight:800;line-height:1.15;color:#fff}
    .stat-pill span{display:block;font-size:10px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:rgba(255,255,255,.8);margin-top:4px}

    .hero-right{display:flex;flex-direction:column;gap:10px;align-items:flex-end;justify-content:center;padding-top:6px}
    .btn-wa{background:var(--green);color:#fff;text-decoration:none;font-weight:700;font-size:15px;padding:14px 28px;border-radius:999px;box-shadow:0 10px 24px rgba(34,197,94,.35);display:inline-flex;align-items:center;gap:8px;white-space:nowrap}
    .btn-wa:hover{background:var(--green-dark)}
    .btn-claim-ghost{color:#fff;text-decoration:none;font-size:13px;font-weight:600;padding:7px 14px;border-radius:999px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.25)}

    /* Main light storefront body */
    .store-body{padding:30px 20px 56px}
    .toolbar{background:var(--card);border:1px solid var(--border);border-radius:16px;padding:12px 18px;margin-bottom:24px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;box-shadow:0 1px 3px rgba(15,23,42,.04)}
    .chip{display:inline-flex;align-items:center;gap:6px;padding:6px 13px;border-radius:999px;font-size:12.5px;font-weight:600;background:#EFF6FF;color:var(--blue-mid)}
    .chip.green{background:#ECFDF5;color:#059669}

    .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:20px}
    .p-card{background:var(--card);border:1px solid var(--border);border-radius:18px;overflow:hidden;display:flex;flex-direction:column;box-shadow:0 2px 8px rgba(15,23,42,.04);transition:transform .16s ease,box-shadow .16s ease}
    .p-card:hover{transform:translateY(-2px);box-shadow:0 12px 26px rgba(15,23,42,.08)}
    .p-img{aspect-ratio:1/1;background:#F1F5F9;display:flex;align-items:center;justify-content:center;overflow:hidden;position:relative}
    .p-img img{width:100%;height:100%;object-fit:cover;object-position:center top;display:block}
    .p-img-fallback{color:#64748B;font-size:12.5px;font-weight:600;text-align:center;padding:16px}
    .p-tag{position:absolute;top:10px;left:10px;background:rgba(15,23,42,.78);color:#fff;font-size:10.5px;font-weight:600;padding:4px 9px;border-radius:999px;backdrop-filter:blur(6px)}
    .p-body{padding:16px;display:flex;flex-direction:column;flex:1}
    .p-title{font-weight:700;font-size:15.5px;color:var(--ink);margin:0 0 6px;line-height:1.35}
    .p-price{font-weight:800;font-size:17px;color:var(--blue-mid);margin:0 0 14px}
    .p-btn{margin-top:auto;display:block;text-align:center;background:var(--blue);color:#fff;text-decoration:none;font-weight:600;font-size:13.5px;padding:10px 14px;border-radius:10px}
    .p-btn:hover{background:#0663d1}

    .claim-strip{margin-top:34px;background:#fff;border:1px solid var(--border);border-radius:18px;padding:24px 26px;display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap;box-shadow:0 2px 10px rgba(15,23,42,.04)}
    .claim-strip h2{margin:0 0 4px;font-size:19px;font-weight:800;color:var(--ink)}
    .claim-strip p{margin:0;color:var(--mute);font-size:14px}

    footer{margin-top:36px;padding:22px 20px 42px;text-align:center;font-size:13px;color:#64748B;border-top:1px solid var(--border)}
    footer strong{color:#334155}
    @media (max-width:680px){
      .hero-right{align-items:flex-start;width:100%}
      .btn-wa{width:100%;justify-content:center}
      .stat-pill{min-width:96px;padding:10px 12px}
    }
  </style>
</head>
<body>
  @php
    $biz = $lead->business_name ?: $lead->name;
    $isEventio = $tenant->slug === 'eventio';
    $platform = $findings['platform'] ?? ($asset->source_platform ?: 'Website');
    $storeLogo = $findings['store_logo'] ?? null;
    $storeDesc = $findings['store_description']
      ?? ($findings['bio_summary'] ?? ($isEventio
        ? "Official QR ticketing & instant RexPay checkout page for {$biz}."
        : "Quality pieces, seamless checkout, and 100% escrow-protected delivery. Shop {$biz}."));
    $locationLabel = $lead->city ?: 'Lagos, Nigeria';
    $words = preg_split('/\s+/', trim($biz)) ?: ['Q4'];
    $initials = strtoupper(substr($words[0] ?? 'Q', 0, 1) . substr($words[1] ?? ($words[0][1] ?? 'I'), 0, 1));
    $products = $findings['products'] ?? [];
    if (empty($products)) {
        $products = $isEventio
            ? [
                ['title' => 'Early Bird Access Pass', 'price' => '₦10,000', 'image' => null],
                ['title' => 'Regular Entry Ticket', 'price' => '₦20,000', 'image' => null],
                ['title' => 'VIP Table / Backstage', 'price' => '₦75,000', 'image' => null],
              ]
            : [
                ['title' => 'Featured Bestseller', 'price' => 'Escrow Ready', 'image' => null],
                ['title' => 'Signature Collection', 'price' => 'Instant Checkout', 'image' => null],
                ['title' => 'Express Bundle Offer', 'price' => 'Worldwide Delivery', 'image' => null],
              ];
    }
  @endphp

  <!-- Slim Preview Banner -->
  <div class="preview-bar">
    <div class="preview-bar-left">
      <img src="{{ asset('images/q4i-logo-white-sm.png') }}" alt="Q4 International" style="height:20px;width:auto">
      <span>Free Preview built for <strong>{{ $biz }}</strong> · {{ $isEventio ? '₦0 free events · 5% paid tickets' : '₦0/mo · 1.5% escrow fee · ₦50 payout' }}</span>
      @if(!empty($isTeamPreview))
        <span style="background:rgba(245,158,11,.18);color:#FCD34D;border:1px solid rgba(245,158,11,.4);font-size:10.5px;font-weight:700;padding:2px 8px;border-radius:999px;letter-spacing:.03em">Admin Preview · Views Not Tracked</span>
      @endif
    </div>
    <a class="preview-bar-cta" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'claim']) }}">
      Claim This Free {{ $isEventio ? 'Event Page' : 'Storefront' }} →
    </a>
  </div>

  <!-- Authentic Royal Blue Storefront Hero -->
  <section class="store-hero">
    <div class="wrap">
      <div class="hero-inner">
        <div class="hero-left">
          <div class="logo-tile">
            @if($storeLogo)
              <img src="{{ $storeLogo }}" alt="{{ $biz }}" onerror="this.style.display='none';this.nextElementSibling.style.display='block';">
              <span class="logo-initials" style="display:none">{{ $initials }}</span>
            @else
              <span class="logo-initials">{{ $initials }}</span>
            @endif
          </div>
          <div>
            <h1 class="store-name">{{ $biz }}</h1>
            <p class="store-desc">{{ $storeDesc }}</p>
            <div class="store-loc">
              <span>📍 {{ $locationLabel }}</span>
              @if(!empty($findings['social_handle']))
                <span>· {{ $findings['social_handle'] }}</span>
              @endif
              <span>· Imported from {{ $platform }}</span>
            </div>
            <div class="stat-row">
              <div class="stat-pill">
                <b>0</b>
                <span>{{ $isEventio ? 'Tickets Sold' : 'Completed Escrows' }}</span>
              </div>
              <div class="stat-pill">
                <b>New</b>
                <span>Rating</span>
              </div>
              <div class="stat-pill">
                <b>100%</b>
                <span>{{ $isEventio ? 'Verified QR' : 'Dispute-Free' }}</span>
              </div>
            </div>
          </div>
        </div>

        <div class="hero-right">
          <a class="btn-wa" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'whatsapp']) }}">
            {{ $isEventio ? 'Chat on WhatsApp' : 'Shop on WhatsApp' }}
          </a>
          <a class="btn-claim-ghost" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'claim']) }}">
            Activate Store (Free) →
          </a>
        </div>
      </div>
    </div>
  </section>

  <!-- Main Storefront Catalog -->
  <main class="store-body">
    <div class="wrap">
      <div class="toolbar">
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          <span class="chip">All {{ $isEventio ? 'Tickets' : 'Products' }} ({{ count($products) }})</span>
          <span class="chip green">{{ $isEventio ? '✓ RexPay Instant Checkout' : '✓ Q4I Escrow Protected' }}</span>
          @if(!$isEventio)
            <span class="chip" style="background:#F8FAFC;color:#475569;border:1px solid var(--border)">🌍 Local &amp; Worldwide Delivery</span>
          @endif
        </div>
        <span style="font-size:12.5px;color:var(--mute)">Live storefront mockup · Ready to activate in 60s</span>
      </div>

      <div class="grid">
        @foreach($products as $item)
          <article class="p-card">
            <div class="p-img">
              @if(!empty($item['image']))
                <img src="{{ $item['image'] }}" alt="{{ $item['title'] }}" loading="lazy" onerror="this.style.display='none';this.nextElementSibling.style.display='block';">
                <span class="p-img-fallback" style="display:none">{{ $isEventio ? 'Eventio QR Pass' : 'Q4I Escrow Protected' }}</span>
              @else
                <span class="p-img-fallback">{{ $isEventio ? 'Eventio QR Pass' : 'Q4I Escrow Protected' }}</span>
              @endif
              <span class="p-tag">{{ $isEventio ? 'QR Verified' : 'Escrow Vault' }}</span>
            </div>
            <div class="p-body">
              <h3 class="p-title">{{ $item['title'] }}</h3>
              <div class="p-price">{{ $item['price'] }}</div>
              <a class="p-btn" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'claim']) }}">
                {{ $isEventio ? 'Buy Verified QR Ticket' : 'Order Safely via Escrow' }}
              </a>
            </div>
          </article>
        @endforeach
      </div>

      <section class="claim-strip">
        <div>
          <h2>Like how {{ $biz }} looks on {{ $tenant->name }}?</h2>
          <p>
            @if($isEventio)
              Claim this page free in under 2 minutes — ₦0 for free events, 5% only when paid tickets sell via RexPay.
            @else
              Claim this storefront free in 60 seconds — ₦0/mo, 1.5% escrow fee on completed sales only, and ₦50 flat bank payout.
            @endif
          </p>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
          <a class="btn-wa" style="padding:11px 22px;font-size:14px" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'whatsapp']) }}">Claim via WhatsApp</a>
          <a class="p-btn" style="margin:0;padding:11px 22px;font-size:14px;border-radius:999px" href="{{ route('public.asset.click', ['token' => $asset->token, 'action' => 'claim']) }}">Open Free Storefront →</a>
        </div>
      </section>
    </div>
  </main>

  <footer>
    @if($isEventio)
      Every ticket purchase is 100% verified by <strong>Eventio &amp; RexPay</strong> — signed QR passes issue only after cleared payment.
    @else
      Every purchase is 100% protected by <strong>Q4I Social Commerce Escrow</strong> — funds release only after delivery confirmation.
    @endif
  </footer>
</body>
</html>
