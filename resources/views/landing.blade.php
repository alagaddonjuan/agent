<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Valtora — Autonomous Revenue &amp; Sales Closer OS by Q4I</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Instrument+Serif:ital@0;1&family=Geist+Mono:wght@400;500&display=swap">
  <link rel="stylesheet" href="{{ asset('css/valtora-theme.css') }}">
</head>
<body>
  <nav class="vl-nav-wrap">
    <div class="vl-pill">
      <a class="v-brand" href="{{ route('landing') }}" style="margin-right:10px">
        <span class="v-brand-mark">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#F8FAFC" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2L21 11L12 20L3 11Z"/><circle cx="12" cy="11" r="2.3" fill="#22C7F8" stroke="none"/></svg>
        </span>
        <span>valtora</span>
      </a>
      <a class="nl" href="#loops">Growth Loops</a>
      <a class="nl" href="#tenants">Live Tenants</a>
      <a class="nl" href="#pricing">AaaS Pricing</a>
      <a class="nl" href="/demos/kora/index.html" target="_blank">UI Kit Archive</a>
      <a class="v-btn sm" href="{{ auth()->check() ? route('app.overview') : route('login') }}">
        {{ auth()->check() ? 'Open Control Center' : 'Sign In' }} →
      </a>
    </div>
  </nav>

  <header class="vl-hero">
    <div class="vl-wrap" style="text-align:center">
      <div class="vl-eyebrow">
        <b>Q4I × GEMINI</b>
        <span>WhatsApp-First Autonomous Sales OS for Nigeria &amp; West Africa</span>
      </div>
      <h1>
        Turn every product you build into <span class="it">autonomous</span> sales.
      </h1>
      <p class="vl-sub">
        Valtora connects your Laravel products, Meta WhatsApp Cloud API, and Gemini AI to hunt high-intent leads, handle objections in real time, recover stalled signups, and attribute every Naira back to the exact campaign.
      </p>
      <div class="flex items-center justify-between flex-wrap gap-3" style="justify-content:center;margin-top:32px">
        <a class="v-btn" href="{{ auth()->check() ? route('app.overview') : route('login') }}">Launch Control Center →</a>
        <a class="v-btn ghost" href="#loops">Explore the 4-Loop Engine</a>
      </div>

      <div class="vl-stage" style="text-align:left">
        <div class="flex items-center justify-between flex-wrap gap-2 mb-3">
          <div>
            <span class="mono">Live Portfolio Telemetry</span>
            <h3 style="font-size:20px;margin-top:2px">Connected Q4I Products</h3>
          </div>
          <div class="flex gap-2 flex-wrap">
            <span class="v-badge live"><i class="pulse-dot"></i> {{ $tenantCount }} Workspaces Active</span>
            <span class="v-badge ai">✦ Gemini Interactions API</span>
            <span class="v-badge cyan">₦{{ number_format($liveRevenue, 0) }} Attributed GMV</span>
          </div>
        </div>
        <div class="vl-bento" id="tenants">
          @foreach($tenants as $t)
            <div style="border:1px solid var(--v-line);border-radius:16px;padding:18px;background:rgba(7,10,16,.65)">
              <div class="flex items-center justify-between gap-2 mb-2">
                <b style="font-size:16px">{{ $t->name }}</b>
                <span class="v-badge {{ $t->status === 'live' ? 'live' : 'sandbox' }}">
                  <i class="pulse-dot"></i> {{ strtoupper($t->status) }}
                </span>
              </div>
              <p class="text-mute" style="font-size:13px">{{ $t->product_brain['positioning'] ?? '' }}</p>
              <div class="flex items-center justify-between flex-wrap gap-2 mt-3" style="font-size:12px">
                <span class="mono">{{ parse_url($t->product_url, PHP_URL_HOST) }}</span>
                <span class="text-cyan">Cap: {{ $t->daily_outbound_cap }}/day · {{ $t->currency }}</span>
              </div>
            </div>
          @endforeach
        </div>
      </div>
    </div>
  </header>

  <section id="loops" style="padding:84px 0">
    <div class="vl-wrap">
      <div class="mb-4">
        <span class="mono">Modular Agentic-as-a-Service</span>
        <h2 style="font-size:clamp(32px,4.8vw,58px);letter-spacing:-.04em;line-height:1.03;margin-top:8px">
          Built to <span class="it text-cyan">close</span> revenue, not just write content.
        </h2>
      </div>
      <div class="vl-bento">
        <div class="vl-bc">
          <span class="v-badge ai mb-2">Loop 01 · Closer</span>
          <h3 style="font-size:22px;margin-bottom:8px">WhatsApp &amp; Web AI Closer</h3>
          <p class="text-mute" style="font-size:14px">Powered by Gemini Flash with multimodal readiness (voice notes, product photos, event flyers). Handles fake-alert fears, escrow questions, and BVN KYC objections instantly—with 1-click Human Takeover.</p>
        </div>
        <div class="vl-bc">
          <span class="v-badge cyan mb-2">Loop 02 · Signal Hunter</span>
          <h3 style="font-size:22px;margin-bottom:8px">Safe Outbound &amp; Approval Queue</h3>
          <p class="text-mute" style="font-size:14px">Scores Nigerian IG/TikTok/X leads A/B/C, crafts personalized <code style="color:var(--v-cyan)">wa.me</code> handoff links, and enforces daily outbound caps via a human-in-the-loop Approval Queue so your WABA number stays protected.</p>
        </div>
        <div class="vl-bc">
          <span class="v-badge live mb-2">Loop 03 · Lifecycle</span>
          <h3 style="font-size:22px;margin-bottom:8px">HMAC Webhook Recovery</h3>
          <p class="text-mute" style="font-size:14px">Receives signed events from your Laravel apps (<code style="color:var(--v-success)">store.created</code>, <code style="color:var(--v-success)">event.draft_created</code>, <code style="color:var(--v-success)">order.abandoned</code>) and queues timely recovery nudges automatically.</p>
        </div>
        <div class="vl-bc">
          <span class="v-badge blue mb-2">Loop 04 · Attribution</span>
          <h3 style="font-size:22px;margin-bottom:8px">Naira ROI &amp; CRM Cross-Sell</h3>
          <p class="text-mute" style="font-size:14px">Ties every <code style="color:var(--v-cyan)">order.paid</code> and <code style="color:var(--v-cyan)">ticket.order_paid</code> back to its campaign source, then automatically queues upsells to <strong>crm.q4iltd.com</strong> and <strong>host.q4iltd.com</strong> when users cross GMV milestones.</p>
        </div>
      </div>
    </div>
  </section>

  <section id="pricing" style="padding:40px 0 96px">
    <div class="vl-wrap">
      <div class="mb-4">
        <span class="mono">Phase 2 Resale Packaging</span>
        <h2 style="font-size:clamp(30px,4vw,52px);letter-spacing:-.04em;margin-top:8px">Ready to sell inside <span class="it text-primary">crm.q4iltd.com</span></h2>
      </div>
      <div class="vl-price">
        <div class="vl-pc">
          <span class="mono">Internal Dogfood</span>
          <strong style="font-size:40px;letter-spacing:-.04em">₦0<small style="font-size:15px;color:var(--v-mute)">/mo</small></strong>
          <p class="text-mute" style="font-size:13.5px">Power Q4I Social Commerce, Eventio, Hosting, CRM &amp; Gateway as first-party workspaces.</p>
        </div>
        <div class="vl-pc feat">
          <span class="mono" style="color:rgba(248,250,252,.85)">SME Growth Agent</span>
          <strong style="font-size:40px;letter-spacing:-.04em">₦75k–₦150k<small style="font-size:14px;opacity:.8">/mo</small></strong>
          <p style="font-size:13.5px;opacity:.92">Negotiated monthly add-on inside Q4I CRM with client WhatsApp Cloud API, AI Closer, &amp; web concierge widget.</p>
          <a class="v-btn" style="background:#F8FAFC;color:#070A10" href="{{ route('login') }}">Preview Admin Console →</a>
        </div>
        <div class="vl-pc">
          <span class="mono">Enterprise Custom</span>
          <strong style="font-size:40px;letter-spacing:-.04em">Custom</strong>
          <p class="text-mute" style="font-size:13.5px">Dedicated Gemini keys, multi-number WABA routing, custom webhook integrations &amp; CRM provisioning API.</p>
        </div>
      </div>
    </div>
  </section>

  <footer style="border-top:1px solid var(--v-line);padding:26px 0">
    <div class="vl-wrap flex items-center justify-between flex-wrap gap-3" style="font-size:13px;color:var(--v-mute)">
      <span>Valtora · Built for Q4I Limited (Lagos &amp; Maryland)</span>
      <div class="flex gap-3">
        <a href="https://q4iltd.com" target="_blank">q4iltd.com</a>
        <a href="https://pay.q4iltd.com/social-commerce" target="_blank">Social Commerce</a>
        <a href="https://eventio.website" target="_blank">Eventio</a>
      </div>
    </div>
  </footer>
</body>
</html>
