<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <title>Q4I Growth — Autonomous Revenue &amp; Sales Closer OS</title>
  <link rel="icon" type="image/png" href="{{ asset('images/q4i-logo-color.png') }}">
  <meta name="description" content="WhatsApp-first autonomous marketing &amp; AI sales closer platform built by Q4I International across Nigeria &amp; West Africa.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@300;400;500;600;700&family=Instrument+Serif:ital@0;1&family=Geist+Mono:wght@400;500&display=swap">
  <link rel="stylesheet" href="{{ asset('demos/kora/style.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/kit.css') }}">
  <link rel="stylesheet" href="{{ asset('css/valtora-q4i-skin.css') }}">
</head>
<body>
  <!-- Exact original SVG icon sprite -->
  <svg id="sprite" width="0" height="0" style="position:absolute"><defs>
    <symbol id="i-bolt" viewBox="0 0 24 24"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></symbol>
    <symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/></symbol>
    <symbol id="i-plug" viewBox="0 0 24 24"><path d="M9 2v6M15 2v6M6 8h12v3a6 6 0 0 1-12 0zM12 17v5"/></symbol>
    <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
    <symbol id="i-layers" viewBox="0 0 24 24"><path d="m12 3 9 5-9 5-9-5zM3 13l9 5 9-5"/></symbol>
    <symbol id="i-chat" viewBox="0 0 24 24"><path d="M4 5h16v11H9l-5 4z"/></symbol>
    <symbol id="i-chart" viewBox="0 0 24 24"><path d="M4 20V4M4 20h16M8 16v-5M12 16V8M16 16v-3"/></symbol>
    <symbol id="i-mail" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></symbol>
    <symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></symbol>
    <symbol id="i-users" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-4 3-6 7-6s7 2 7 6M17 5a3 3 0 0 1 0 6M22 20c0-3-2-5-4-5.5"/></symbol>
    <symbol id="i-lock" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></symbol>
    <symbol id="i-globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></symbol>
    <symbol id="i-file" viewBox="0 0 24 24"><path d="M6 3h8l4 4v14H6zM14 3v4h4"/></symbol>
    <symbol id="i-play" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></symbol>
    <symbol id="i-check" viewBox="0 0 24 24"><path d="m5 12 5 5 9-10"/></symbol>
    <symbol id="i-home" viewBox="0 0 24 24"><path d="M4 11 12 4l8 7v9H4z"/></symbol>
    <symbol id="i-cog" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/></symbol>
    <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></symbol>
    <symbol id="i-star" viewBox="0 0 24 24"><path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/></symbol>
  </defs></svg>

  <!-- Floating glass pill navbar (auto-hides on scroll down) -->
  <nav>
    <div class="pill" id="pill">
      <a class="logo" href="#top" style="gap:9px">
        <img src="{{ asset('images/q4i-logo-white-sm.png') }}" alt="Q4 International" style="height:26px;width:auto;display:block">
        <span style="font-size:15px;font-weight:600;color:var(--q-cyan);letter-spacing:-.02em">Growth</span>
      </a>
      <a class="l" href="#how">How it works</a>
      <a class="l" href="#agents">Agents</a>
      <a class="l" href="#try">Try it</a>
      <a class="l" href="#price">Pricing</a>
      <a class="btn" href="{{ auth()->check() ? route('app.overview') : route('login') }}" data-mag>
        {{ auth()->check() ? 'Control Center' : 'Sign In' }} <span class="ar">→</span>
      </a>
    </div>
  </nav>

  <!-- 1. Hero with interactive 900-particle Q4I flow field canvas -->
  <header class="hero" id="top">
    <canvas id="fx"></canvas>
    <div class="w">
      <div class="eyebrow">
        <b>Q4I Neural Engine</b>WhatsApp-first sales OS for Nigeria &amp; West Africa
      </div>
      <h1 id="h1">Turn every product into <i class="it">autonomous</i> sales.</h1>
      <p class="sub">
        Q4I Growth connects your Laravel products, Meta WhatsApp Cloud API, and the Q4I Neural Engine to hunt high-intent leads, handle objections in real time, and attribute every Naira back to the exact campaign.
      </p>
      <div class="cmd">
        <span class="mono" style="color:var(--q-cyan)">Ask</span>
        <div class="t" id="typed"></div>
        <a class="btn" href="{{ auth()->check() ? route('app.overview') : route('login') }}" data-mag>Launch it <span class="ar">→</span></a>
      </div>
      <div class="chips" id="chips"></div>
    </div>
    <div class="scrollhint mono">Scroll</div>
  </header>

  <!-- 2. Infinite ecosystem marquee -->
  <div class="mq"><div id="mq"></div></div>

  <!-- 3. 3D Scroll-Tilt Dashboard Preview Stage -->
  <section class="shotw">
    <div class="w">
      <div class="shot" id="shot">
        <div class="app">
          <aside>
            <div class="logo" style="margin:0 0 18px;gap:8px">
              <img src="{{ asset('images/q4i-logo-white-sm.png') }}" alt="Q4 International" style="height:22px;width:auto;display:block">
              <span style="font-size:13px;color:var(--q-cyan);font-weight:600">Growth</span>
            </div>
            <a class="on"><svg class="ic"><use href="#i-home"/></svg>Overview</a>
            <a><svg class="ic"><use href="#i-play"/></svg>Closers <em>{{ max(2, $activeConversations) }}</em></a>
            <a><svg class="ic"><use href="#i-layers"/></svg>Workspaces <em>{{ $tenantCount }}</em></a>
            <a><svg class="ic"><use href="#i-plug"/></svg>Webhooks</a>
            <a><svg class="ic"><use href="#i-shield"/></svg>Approvals <em class="ac">3</em></a>
            <a><svg class="ic"><use href="#i-chart"/></svg>Attribution</a>
            <a><svg class="ic"><use href="#i-cog"/></svg>Settings</a>
            <div class="side-card">
              <span class="mono">Attributed GMV</span>
              <b>₦{{ number_format($liveRevenue, 0) }}</b>
              <div class="mini"><i style="width:78%"></i></div>
            </div>
          </aside>
          <main>
            <div class="top">
              <div>
                <span class="mono">Live Portfolio Telemetry · Q4I</span>
                <h4>Good morning, Growth Team</h4>
              </div>
              <div class="srch">
                <svg class="ic"><use href="#i-search"/></svg>
                Search leads, workspaces, events <kbd>⌘K</kbd>
              </div>
            </div>
            <div class="kp">
              <div><span>Active Workspaces</span><b data-c="{{ $tenantCount }}" data-d="0">0</b><em>▲ LIVE</em></div>
              <div><span>Closer Threads</span><b data-c="{{ max(3, $activeConversations) }}" data-d="0">0</b><em>▲ 24/7 AI</em></div>
              <div><span>Avg Reply Speed</span><b data-c="2.4" data-d="1">0</b><em>s · Q4I Neural</em></div>
            </div>
            <div class="two">
              <div class="card">
                <div class="chd"><b>Attributed Revenue Curve</b><span class="tag">Live</span></div>
                <canvas id="cv1"></canvas>
              </div>
              <div class="card">
                <div class="chd"><b>Needs you</b><span class="tag ac">2</span></div>
                <div class="row">
                  <div class="av" style="--g:#0878F8,#22C7F8;color:#fff">L</div>
                  <div><b>Empty Store Recovery</b><span>Lush Hair Vault · waiting</span></div>
                  <button class="ap" type="button">Approve</button>
                </div>
                <div class="row">
                  <div class="av" style="--g:#6D5EF7,#22C7F8;color:#fff">Z</div>
                  <div><b>CRM Cross-Sell Pitch</b><span>Zara Glow · ₦485k GMV</span></div>
                  <button class="ap" type="button">Approve</button>
                </div>
                <div class="row">
                  <div class="av" style="--g:#10B981,#22C7F8;color:#04111f">E</div>
                  <div><b>Eventio Flyer Scan</b><span>Signal Hunter</span></div>
                  <span class="tag">Done</span>
                </div>
              </div>
            </div>
            <div class="card tbl">
              <div class="chd"><b>Connected Q4I Products</b><span class="mono">Multi-Tenant Control Plane</span></div>
              @foreach($tenants as $t)
                <div class="tr">
                  <span>{{ $t->name }}</span>
                  <span class="mono">{{ parse_url($t->product_url, PHP_URL_HOST) }}</span>
                  <span class="st2 {{ $t->status === 'live' ? 'ok' : 'run' }}">@if($t->status !== 'live')<i></i>@endif{{ strtoupper($t->status) }}</span>
                  <div class="mini"><i style="width:{{ $t->status === 'live' ? '92' : '58' }}%" class="grow"></i></div>
                </div>
              @endforeach
            </div>
          </main>
        </div>
        <div class="fl f1">
          <svg class="ic"><use href="#i-shield"/></svg>
          <div><b>Approved in 1 click</b><span>₦485k CRM cross-sell · just now</span></div>
        </div>
        <div class="fl f2">
          <svg class="ic"><use href="#i-bolt"/></svg>
          <div><b>Fake-alert objection handled</b><span>WhatsApp Closer · 2.4s</span></div>
        </div>
      </div>
    </div>
  </section>

  <!-- 4. Sticky 4-Step Storytelling -->
  <section class="story" id="how">
    <div class="stick">
      <div class="w">
        <div class="steps" id="steps" style="--p:0">
          <div class="bar"><i></i></div>
          <div class="st on">
            <span class="mono">01 · Capture</span>
            <h3>Spot high-intent <span class="it">buyers.</span></h3>
            <p>Find IG vendors losing sales to “DM for price” and event organizers juggling fake bank transfer screenshots.</p>
          </div>
          <div class="st">
            <span class="mono">02 · Route</span>
            <h3>Hand off into <span class="it">WhatsApp.</span></h3>
            <p>Personalized pitches with <code>wa.me</code> links open a free 24-hour customer service window with zero ban risk.</p>
          </div>
          <div class="st">
            <span class="mono">03 · Close</span>
            <h3>Handle objections <span class="it">live.</span></h3>
            <p>Q4I Neural Engine explains Escrow Vault, 4-digit delivery PIN, BVN KYC &amp; RexPay QR tickets — and escalates VIPs to humans.</p>
          </div>
          <div class="st">
            <span class="mono">04 · Attribute</span>
            <h3>Prove every <span class="it">Naira.</span></h3>
            <p>HMAC-signed webhooks tie every paid order back to its campaign and queue Q4I CRM &amp; Hosting upsells automatically.</p>
          </div>
        </div>
        <div class="stage" id="stage">
          <div class="pn on">
            <div class="bub me">Saw your ad. How do I stop buyers sending fake transfer alerts when my rider gets to Ajah?</div>
            <div class="bub" style="margin-top:14px">Zero fake alerts! Buyers pay into the locked Q4I Escrow Vault upfront (RexPay / 9PSB). Funds release 24h after they share the 4-digit PIN — ₦50 flat payout.</div>
            <div class="bub" style="margin-top:14px;max-width:66%"><span class="mono">Next Action</span><br>Drop 2 product photos + prices here to preview your free store.</div>
          </div>
          <div class="pn">
            <div class="nodes">
              <svg viewBox="0 0 100 100" preserveAspectRatio="none"><path style="--i:1" d="M22 24 C 38 24, 36 50, 52 50"/><path style="--i:2" d="M22 74 C 38 74, 36 50, 52 50"/><path style="--i:3" d="M52 50 C 68 50, 64 28, 80 28"/><path style="--i:4" d="M52 50 C 68 50, 64 74, 80 74"/></svg>
              <div class="nd" style="--i:0;left:22%;top:24%"><i></i>IG / TikTok Signals</div>
              <div class="nd" style="--i:1;left:22%;top:74%"><i></i>Laravel Webhooks</div>
              <div class="nd" style="--i:2;left:52%;top:50%"><i></i>Q4I Neural Engine</div>
              <div class="nd" style="--i:3;left:80%;top:28%"><i></i>WhatsApp Closer</div>
              <div class="nd" style="--i:4;left:80%;top:74%"><i></i>Q4I CRM Upsell</div>
            </div>
          </div>
          <div class="pn">
            <div class="log">
              <div style="--i:0"><b>09:00:01</b> signal.scan · 42 Lagos IG vendors</div>
              <div style="--i:1"><b>09:00:04</b> q4i.score · 14 Grade A matches</div>
              <div style="--i:2"><b>09:00:09</b> approval.queue · wa.me handoff ready</div>
              <div style="--i:3"><b>09:00:15</b> whatsapp.inbound · fake alert objection</div>
              <div style="--i:4"><b>09:00:18</b> q4i.reply · Escrow Vault + 4-digit PIN</div>
              <div style="--i:5"><b>09:02:40</b> webhook · order.paid ₦142,000 (RexPay)</div>
              <div style="--i:6"><b>09:02:41</b> attribution · crm cross-sell queued</div>
            </div>
          </div>
          <div class="pn">
            <div class="bub">Done. Store activated, payout verified, and every Naira attributed back to campaign.</div>
            <div class="res">
              <div><strong>₦{{ number_format($liveRevenue, 0) }}</strong><span>attributed GMV</span></div>
              <div><strong>2.4s</strong><span>median reply</span></div>
              <div><strong>1.5%</strong><span>escrow fee</span></div>
              <div><strong>0</strong><span>spam bans</span></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 5. Horizontal Scroll-Linked Agent Cards -->
  <section class="hs" id="agents">
    <div class="stick">
      <div class="w hd">
        <div class="sh" style="margin:0">
          <h2>Agents for <span class="it">every</span> product.</h2>
          <p>Start with Q4I Social Commerce &amp; Eventio today — spin up new workspaces for Hosting, CRM, Gateway or paying clients in seconds.</p>
        </div>
      </div>
      <div class="track" id="track">
        <div class="ag">
          <div><span class="num">01</span><h3>Closer</h3><p>Handles Nigerian WhatsApp objections, voice notes &amp; pricing instantly.</p></div>
          <div class="ui"><div><b>ML Kicks Lagos</b><em>Escrow explained</em></div><div>Zara Glow Beauty<em>Paid · ₦485k</em></div><div>Abuja Luxe<span>Escalated VIP</span></div></div>
        </div>
        <div class="ag">
          <div><span class="num">02</span><h3>Hunter</h3><p>Discovers IG/TikTok vendors &amp; event flyers with A/B/C lead grading.</p></div>
          <div class="ui"><div><b>Arewa Modest Wear</b><em>Grade A · 91</em></div><div>Gidi Watch Hub<em>Grade B · 78</em></div><div>UNILAG Concert<span>Queued</span></div></div>
        </div>
        <div class="ag">
          <div><span class="num">03</span><h3>Recovery</h3><p>Catches stalled empty stores, unpublished events &amp; abandoned carts.</p></div>
          <div class="ui"><div><b>store.created (0 items)</b><em>Nudge queued</em></div><div>event.draft_created<em>Follow-up 2h</em></div><div>order.abandoned<span>Recovered</span></div></div>
        </div>
        <div class="ag">
          <div><span class="num">04</span><h3>Eventio</h3><p>Turns event flyers into QR ticket pages &amp; eliminates fake screenshots.</p></div>
          <div class="ui"><div><b>Westend Fiesta</b><em>₦340k tracked</em></div><div>Abuja Founders<em>Conversing</em></div><div>Lekki Comedy<span>Discovered</span></div></div>
        </div>
        <div class="ag">
          <div><span class="num">05</span><h3>Widget</h3><p>Embeds a Q4I-themed AI concierge on every website with 1-click WhatsApp.</p></div>
          <div class="ui"><div><b>social-commerce.js</b><em>Live</em></div><div>eventio.js<em>Ready</em></div><div>CORS + Handoff<span>Enabled</span></div></div>
        </div>
        <div class="ag">
          <div><span class="num">06</span><h3>Cross-Sell</h3><p>Automatically pitches Q4I CRM &amp; custom domains once merchants hit GMV.</p></div>
          <div class="ui"><div><b>₦100k+ milestone</b><em>Auto-trigger</em></div><div>crm.q4iltd.com<em>Upsell ready</em></div><div>host.q4iltd.com<span>Bundled</span></div></div>
        </div>
      </div>
    </div>
  </section>

  <!-- 6. Interactive Trust Bento Controls -->
  <section class="pad" id="power">
    <div class="w">
      <div class="sh rv">
        <h2>Built for <span class="it">trust,</span> not spam bots.</h2>
        <p>Every agent operates inside strict daily caps and approval gates. Click around — these controls are live.</p>
      </div>
      <div class="bento">
        <div class="bc c3 rv">
          <div class="bh"><svg class="ic"><use href="#i-shield"/></svg><b>Approvals &amp; Guardrails</b></div>
          <p>Decide what runs autonomously and what waits for a human click.</p>
          <div class="sw" data-on="1"><span>Reply to inbound WhatsApp window</span><i></i></div>
          <div class="sw"><span>Send cold outbound without review</span><i></i></div>
          <div class="sw" data-on="1"><span>Queue recovery nudges from webhooks</span><i></i></div>
          <div class="sw" data-on="1"><span>Escalate bulk/enterprise deals to rep</span><i></i></div>
        </div>
        <div class="bc c3 rv" style="--d:.1s">
          <div class="bh"><svg class="ic"><use href="#i-plug"/></svg><b>Q4I Ecosystem Ready</b></div>
          <p>Signed HMAC webhooks &amp; REST APIs connecting every platform.</p>
          <div class="ig" id="ig"></div>
        </div>
        <div class="bc c2 rv">
          <div class="bh"><svg class="ic"><use href="#i-chat"/></svg><b>Speaks your market</b></div>
          <p>Localized Nigerian tone without sounding robotic.</p>
          <div class="vc">
            <span class="on">Lagos-smart</span><span>Warm</span><span class="on">Light Pidgin</span><span>Short lines</span><span class="on">₦ Transparent</span><span>Zero fluff</span>
          </div>
        </div>
        <div class="bc c2 rv" style="--d:.1s">
          <div class="bh"><svg class="ic"><use href="#i-clock"/></svg><b>Daily pacing caps</b></div>
          <p>Protects Meta WABA quality rating automatically.</p>
          <div class="heat" id="heat"></div>
        </div>
        <div class="bc c2 rv" style="--d:.2s">
          <div class="bh"><svg class="ic"><use href="#i-file"/></svg><b>Immutable audit log</b></div>
          <p>Every webhook, score &amp; reply traced end-to-end.</p>
          <div class="logv">
            <div>
              <span><b>09:00:01</b> hmac.verify social-commerce</span><span><b>09:00:04</b> q4i.score Zara Glow 94</span><span><b>09:00:09</b> approval.send Lush Hair</span><span><b>09:00:18</b> whatsapp.reply Escrow PIN</span><span><b>09:01:02</b> order.paid ₦142,000</span><span><b>09:01:05</b> crm.upsell Zara Glow</span>
              <span><b>09:00:01</b> hmac.verify social-commerce</span><span><b>09:00:04</b> q4i.score Zara Glow 94</span><span><b>09:00:09</b> approval.send Lush Hair</span><span><b>09:00:18</b> whatsapp.reply Escrow PIN</span><span><b>09:01:02</b> order.paid ₦142,000</span><span><b>09:01:05</b> crm.upsell Zara Glow</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 7. Interactive Live Terminal -->
  <section class="pad" id="try" style="padding-top:0">
    <div class="w">
      <div class="sh rv">
        <h2>Pick a job. <span class="it">Watch</span> it run.</h2>
        <p>Interactive preview of how Q4I Growth executes revenue playbooks across your products.</p>
      </div>
      <div class="try rv">
        <div class="pl" id="pl">
          <button class="on" data-k="0"><span class="mono">Social Commerce</span>Close Escrow objection</button>
          <button data-k="1"><span class="mono">Eventio</span>Hunt event flyers</button>
          <button data-k="2"><span class="mono">Webhooks</span>Recover empty stores</button>
          <button data-k="3"><span class="mono">Attribution</span>Cross-sell Q4I CRM</button>
        </div>
        <div class="term">
          <div class="tb"><i></i><i></i><i></i><span class="mono" id="tt">social-commerce-closer</span><button class="rep" id="rep" type="button"><svg class="ic"><use href="#i-play"/></svg>Replay</button></div>
          <div class="tl" id="tl"></div>
          <div class="tres" id="tres"></div>
        </div>
      </div>
    </div>
  </section>

  <!-- 8. Draggable Before / After Slider -->
  <section class="pad" id="ba" style="padding-top:0">
    <div class="w">
      <div class="sh rv">
        <h2>Selling online. <span class="it">Before</span> and after.</h2>
        <p>Drag the handle. Same Nigerian brand, same traffic, completely different conversion engine.</p>
      </div>
      <div class="ba rv" id="bax" style="--x:50%">
        <div class="lay after">
          <div class="lh"><span class="tag ac">With Q4I Growth</span></div>
          <div class="clean">
            <div class="cl"><i><svg class="ic"><use href="#i-check"/></svg></i>Inbound WhatsApp objections closed in 2.4s</div>
            <div class="cl"><i><svg class="ic"><use href="#i-check"/></svg></i>Empty storefronts nudged with photo offer</div>
            <div class="cl"><i><svg class="ic"><use href="#i-check"/></svg></i>Every RexPay / Escrow order attributed in ₦</div>
            <div class="cl"><i><svg class="ic"><use href="#i-check"/></svg></i>High-GMV sellers auto-pitched Q4I CRM</div>
            <div class="cl big2">Your pipeline: always closing.</div>
          </div>
        </div>
        <div class="lay before">
          <div class="lh"><span class="tag">Manual DMs</span></div>
          <div class="mess">
            <span class="m1">“DM for price” ×47</span>
            <span class="m2">Fake transfer alert!</span>
            <span class="m3">Rejected POD rider</span>
            <span class="m4">Missed 2am buyer</span>
            <span class="m5">Unpublished draft</span>
            <span class="m6">Spreadsheet gate list</span>
            <span class="m7">Account number sent?</span>
            <span class="m8">Zero follow-up</span>
            <span class="m9">No ROI tracking</span>
            <span class="m10">404 demo store</span>
            <span class="m11">WABA spam risk</span>
          </div>
        </div>
        <div class="hdl"><span></span><i>&#8596;</i></div>
      </div>
    </div>
  </section>

  <!-- 9. Interactive Naira ROI Calculator -->
  <section class="pad" id="calc" style="padding-top:0">
    <div class="w">
      <div class="calc rv">
        <div>
          <span class="mono">Do the math</span>
          <h2 style="font-size:clamp(38px,5.2vw,80px);margin:16px 0 28px">How much revenue slips away in <span class="it">unanswered</span> DMs?</h2>
          <label>Monthly warm inquiries / signups <b id="v1">250</b><input type="range" id="r1" min="20" max="2000" step="10" value="250"></label>
          <label>Average order / ticket value <b id="v2">₦35,000</b><input type="range" id="r2" min="5000" max="250000" step="5000" value="35000"></label>
        </div>
        <div class="out">
          <span class="mono">Recovered orders per year (est.)</span>
          <strong id="o1">0</strong>
          <span class="u">orders</span>
          <div class="sep"></div>
          <span class="mono">Potential annual GMV</span>
          <strong id="o2" class="sm">₦0</strong>
          <small>Conservative illustration assuming 24% lift from instant WhatsApp closing &amp; stalled-draft recovery.</small>
        </div>
      </div>
    </div>
  </section>

  <!-- 10. Dual Counter-Scrolling Integration Tiles -->
  <section class="pad" style="padding-top:0;overflow:hidden">
    <div class="w">
      <div class="sh rv">
        <h2>Plays well with <span class="it">your stack.</span></h2>
        <p>Built in Laravel on your VPS — connects to every Q4I platform, payment rail, and Meta API cleanly.</p>
      </div>
    </div>
    <div class="tiles"><div class="tr1" id="t1"></div></div>
    <div class="tiles" style="margin-top:14px"><div class="tr1 rev" id="t2"></div></div>
  </section>

  <!-- 11. Animated Count-Up Stats -->
  <section class="pad">
    <div class="w">
      <div class="stats" id="stats">
        <div class="rv"><strong><span data-c="2.4" data-d="1">0</span><em>s</em></strong><span class="mono">median reply speed</span></div>
        <div class="rv" style="--d:.1s"><strong><span data-c="12" data-d="0">0</span><em>+</em></strong><span class="mono">lifecycle webhooks</span></div>
        <div class="rv" style="--d:.2s"><strong><span data-c="100" data-d="0">0</span><em>%</em></strong><span class="mono">WABA safe pacing</span></div>
        <div class="rv" style="--d:.3s"><strong><span data-c="24" data-d="0">0</span><em>/7</em></strong><span class="mono">WhatsApp closer</span></div>
      </div>
    </div>
  </section>

  <!-- 12. Rotating Quotes -->
  <section class="pad" style="padding-top:0">
    <div class="w">
      <div class="qs" id="qs">
        <div class="on">
          <div class="q">“Turning products into <span class="it">consistent sales</span> is the real moat — now every site sells itself.”</div>
          <div class="qa"><i></i><div><b>Q4I Growth OS</b><br><span class="mono">Lagos &amp; Maryland</span></div></div>
        </div>
        <div>
          <div class="q">“Zero fake alerts, zero ignored DMs, and every paid order traced <span class="it">to the Naira.</span>”</div>
          <div class="qa"><i></i><div><b>Social Commerce Playbook</b><br><span class="mono">Escrow Vault · 1.5% Fee</span></div></div>
        </div>
        <div>
          <div class="q">“Human approval on cold batches is how we scale fast <span class="it">without bans.</span>”</div>
          <div class="qa"><i></i><div><b>Eventio Pilot Engine</b><br><span class="mono">QR Ticketing · RexPay</span></div></div>
        </div>
      </div>
      <div class="dots" id="dots"><button class="on" type="button"></button><button type="button"></button><button type="button"></button></div>
    </div>
  </section>

  <!-- 13. Radar-Pulse Security Ring -->
  <section class="pad" id="sec" style="padding-top:0">
    <div class="w">
      <div class="secw rv">
        <div class="shl"><div class="ring"><i></i><i></i><i></i><svg class="ic"><use href="#i-lock"/></svg></div></div>
        <div>
          <span class="mono">Security &amp; Multi-Tenancy</span>
          <h2 style="font-size:clamp(38px,5.2vw,80px);margin:16px 0 30px">Your keys stay <span class="it">locked.</span></h2>
          <div class="sg">
            <div><svg class="ic"><use href="#i-shield"/></svg><b>HMAC-SHA256</b><span>Verified signed webhooks</span></div>
            <div><svg class="ic"><use href="#i-lock"/></svg><b>Encrypted Vault</b><span>Channel &amp; engine tokens encrypted at rest</span></div>
            <div><svg class="ic"><use href="#i-users"/></svg><b>Tenant Isolation</b><span>Separate data &amp; CRM ID per client</span></div>
            <div><svg class="ic"><use href="#i-globe"/></svg><b>WABA Protected</b><span>Dedicated growth number + rate caps</span></div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 14. FAQ Accordion -->
  <section class="pad" id="faq" style="padding-top:0">
    <div class="w">
      <div class="sh rv">
        <h2>Questions, <span class="it">answered.</span></h2>
        <p>Everything your team needs to deploy and scale Q4I Growth across every product.</p>
      </div>
      <div class="fq rv" id="fq">
        <div class="qi"><button type="button"><span>Can Q4I Growth spam or get our WhatsApp number banned?</span><i></i></button><div><p>No. Cold outbound stays in a human-in-the-loop Approval Queue with strict daily rate caps and drives prospects via wa.me links so they message you first — opening Meta’s safe 24-hour customer service window.</p></div></div>
        <div class="qi"><button type="button"><span>Do we need webhooks wired before using it?</span><i></i></button><div><p>No. You can run the WhatsApp Closer Simulator, Web Concierge Widget, Signal Hunter, and Event Simulator immediately. When ready, copy the Laravel webhook snippet from /app/webhooks into Eventio and Social Commerce.</p></div></div>
        <div class="qi"><button type="button"><span>Can Q4I Neural Engine handle WhatsApp voice notes and product photos?</span><i></i></button><div><p>Yes. Q4I Neural Engine is natively multimodal — ideal for Nigerian merchants sending product photos, event flyers, or voice notes instead of typing long forms.</p></div></div>
        <div class="qi"><button type="button"><span>How do we resell Q4I Growth inside crm.q4iltd.com later?</span><i></i></button><div><p>Every workspace already stores external_crm_id and monthly_price_ngn, and exposes Bearer-authenticated provisioning endpoints (/api/v1/crm/tenants) so CRM can onboard paying clients with zero rewrite.</p></div></div>
      </div>
    </div>
  </section>

  <!-- 15. Editorial Pricing -->
  <section class="pad" id="price" style="padding-top:0">
    <div class="w">
      <div class="sh rv">
        <h2>Simple, <span class="it">scalable</span> packaging.</h2>
        <p>Dogfood internally today — monetize as a negotiated monthly add-on inside Q4I CRM tomorrow.</p>
      </div>
      <div class="pr">
        <div class="pc rv">
          <span class="mono">Internal Q4I</span><strong>₦0<small> /mo</small></strong>
          <ul><li>Social Commerce &amp; Eventio</li><li>Hosting, CRM &amp; Gateway ready</li><li>Shared Laravel VPS stack</li></ul>
          <a class="btn g" href="{{ route('login') }}">Open Console</a>
        </div>
        <div class="pc f rv" style="--d:.1s">
          <span class="mono">SME Growth Agent</span><strong>₦75k<small> /mo+</small></strong>
          <ul><li>Dedicated client workspace</li><li>Q4I Neural Closer</li><li>Web Concierge Widget</li><li>Approval Queue &amp; ROI ledger</li></ul>
          <a class="btn" href="{{ route('login') }}" data-mag>Preview Dashboard →</a>
        </div>
        <div class="pc rv" style="--d:.2s">
          <span class="mono">Enterprise</span><strong>Custom</strong>
          <ul><li>Multi-number WABA routing</li><li>Dedicated Q4I Neural capacity</li><li>Custom webhook &amp; CRM sync</li></ul>
          <a class="btn g" href="{{ route('login') }}">Configure API</a>
        </div>
      </div>
    </div>
  </section>

  <!-- 16. Photo Mosaic Gallery -->
  <section class="k-sec k3-tx4" id="gallery-2">
    <div class="k-wrap">
      <div class="k-hd c rv">
        <span class="k-eb">Q4I Growth Engine</span>
        <h2 class="k-h2">Built for real <em>commerce</em>.</h2>
        <p class="k-p">From Lagos fashion vendors to Abuja summits — turning digital attention into settled Naira.</p>
      </div>
      <div class="k-mos rv">
        <figure class="m1"><img src="{{ asset('assets/img/photos/workshop-4.jpg') }}" alt="Growth operations" loading="lazy"><figcaption>Signal discovery</figcaption></figure>
        <figure class="m2"><img src="{{ asset('assets/img/photos/devs-1.jpg') }}" alt="Engineering team" loading="lazy"><figcaption>Laravel native</figcaption></figure>
        <figure class="m3"><img src="{{ asset('assets/img/photos/devs-2.jpg') }}" alt="API integrations" loading="lazy"><figcaption>HMAC webhooks</figcaption></figure>
        <figure class="m4"><img src="{{ asset('assets/img/photos/devs-3.jpg') }}" alt="Scheduled closer" loading="lazy"><figcaption>Paced outreach</figcaption></figure>
        <figure class="m5"><img src="{{ asset('assets/img/photos/team-1.jpg') }}" alt="Q4I team" loading="lazy"><figcaption>Human-in-loop</figcaption></figure>
        <div class="k-mt m6"><svg class="k-ic" aria-hidden="true"><use href="#i-bolt"/></svg><b>24/7</b><span>Closer</span></div>
      </div>
    </div>
  </section>

  <!-- 17. Full-Bleed Scrim Story Banner -->
  <section class="k-sec" id="story">
    <div class="k-wrap">
      <div class="k-story full rv" data-v="3" style="background-image:url({{ asset('assets/img/photos/team-3.jpg') }})">
        <div class="k-scrim"></div>
        <div class="k-sin">
          <span class="k-eb" style="color:#fff">Built for West Africa</span>
          <h2 class="k-h2" style="color:#fff">Agents that <em>close</em>.</h2>
          <p class="k-p" style="color:rgba(248,250,252,.82)">Real Nigerian SMEs chat, negotiate, and buy on WhatsApp. Q4I Growth meets them right where deals happen.</p>
        </div>
        <div class="k-gl2">
          <div><svg class="k-ic" aria-hidden="true"><use href="#i-bolt"/></svg><span>2.4s WhatsApp replies</span></div>
          <div><svg class="k-ic" aria-hidden="true"><use href="#i-shield"/></svg><span>Human takeover anytime</span></div>
          <div><svg class="k-ic" aria-hidden="true"><use href="#i-check"/></svg><span>Every Naira attributed</span></div>
        </div>
      </div>
    </div>
  </section>

  <!-- 18. Zig-Zag Tour + Pill Marquee + Quote + Giant CTA + Footer -->
  <section class="k-sec" id="tour-3">
    <div class="k-wrap">
      <div class="k-hd rv">
        <span class="k-eb">Product Tour</span>
        <h2 class="k-h2">See how <em>Q4I Growth</em> runs daily.</h2>
        <p class="k-p">Three loops that compound every week across your portfolio.</p>
      </div>
      <div class="k-zig">
        <div class="k-zr rv">
          <div class="k-zm"><img src="{{ asset('assets/img/photos/cowork-1.jpg') }}" alt="Connect tools" loading="lazy"><span class="k-zc"><svg class="k-ic"><use href="#i-plug"/></svg><b>2min</b><i>Setup</i></span></div>
          <div class="k-zt"><span class="k-eb">01</span><h3>Connect your product brain</h3><p>Load pricing, fees, payout rules, and objection handlers once per workspace.</p><a class="k-zl" href="{{ route('login') }}">Open Product Brain <svg class="k-ic"><use href="#i-arrow"/></svg></a></div>
        </div>
        <div class="k-zr r rv">
          <div class="k-zm"><img src="{{ asset('assets/img/photos/cowork-3.jpg') }}" alt="Signal discovery" loading="lazy"><span class="k-zc"><svg class="k-ic"><use href="#i-shield"/></svg><b>100%</b><i>Capped</i></span></div>
          <div class="k-zt"><span class="k-eb">02</span><h3>Approve &amp; pace outbound</h3><p>Review Q4I-scored leads and send personalized wa.me handoffs safely.</p><a class="k-zl" href="{{ route('login') }}">View Approval Queue <svg class="k-ic"><use href="#i-arrow"/></svg></a></div>
        </div>
        <div class="k-zr rv">
          <div class="k-zm"><img src="{{ asset('assets/img/photos/workshop-2.jpg') }}" alt="Close on WhatsApp" loading="lazy"><span class="k-zc"><svg class="k-ic"><use href="#i-bolt"/></svg><b>24/7</b><i>Active</i></span></div>
          <div class="k-zt"><span class="k-eb">03</span><h3>Watch revenue attribute</h3><p>Paid webhooks update lead stages, revenue curves, and CRM cross-sell queues automatically.</p><a class="k-zl" href="{{ route('login') }}">Launch Control Center <svg class="k-ic"><use href="#i-arrow"/></svg></a></div>
        </div>
      </div>
    </div>
  </section>

  <div class="k-sec k3-mq v2" style="padding:0">
    <div class="k3-mqi">
      <div>
        <span class="k3-pill"><svg class="k-ic"><use href="#i-bolt"/></svg>Q4I Neural Engine</span>
        <span class="k3-pill"><svg class="k-ic"><use href="#i-lock"/></svg>HMAC Webhooks</span>
        <span class="k3-pill"><svg class="k-ic"><use href="#i-chat"/></svg>WhatsApp Cloud API</span>
        <span class="k3-pill"><svg class="k-ic"><use href="#i-shield"/></svg>HITL Approvals</span>
        <span class="k3-pill"><svg class="k-ic"><use href="#i-chart"/></svg>₦ Attribution</span>
        <span class="k3-pill"><svg class="k-ic"><use href="#i-users"/></svg>Multi-Tenant AaaS</span>
        <span class="k3-pill"><svg class="k-ic"><use href="#i-bolt"/></svg>Q4I Neural Engine</span>
        <span class="k3-pill"><svg class="k-ic"><use href="#i-lock"/></svg>HMAC Webhooks</span>
        <span class="k3-pill"><svg class="k-ic"><use href="#i-chat"/></svg>WhatsApp Cloud API</span>
        <span class="k3-pill"><svg class="k-ic"><use href="#i-shield"/></svg>HITL Approvals</span>
        <span class="k3-pill"><svg class="k-ic"><use href="#i-chart"/></svg>₦ Attribution</span>
        <span class="k3-pill"><svg class="k-ic"><use href="#i-users"/></svg>Multi-Tenant AaaS</span>
      </div>
    </div>
  </div>

  <section class="k-sec k3-tx3" id="voice">
    <div class="k-wrap">
      <div class="k3-q2 rv">
        <div class="k3-qp"><img src="{{ asset('assets/img/photos/workshop-2.jpg') }}" alt="Q4I Growth" loading="lazy"><i class="k3-r a"></i><i class="k3-r b"></i><i class="k3-r c"></i><i class="k3-r d"></i></div>
        <div>
          <span class="k3-m">Our thesis</span>
          <blockquote>“Building software got fast. Turning every website into closed sales is the real advantage.”</blockquote>
          <div class="k3-qa"><img src="{{ asset('assets/img/avatars/a32.jpg') }}" alt="Q4I"><span><b>Q4I Limited</b>Lagos &amp; Maryland</span></div>
        </div>
      </div>
    </div>
  </section>

  <section class="pad cta" id="cta" style="padding-top:20px">
    <div class="w">
      <h2 class="rv">Let every site <span class="it">sell</span> itself.</h2>
      <div style="margin-top:50px;display:flex;gap:12px;justify-content:center;flex-wrap:wrap" class="rv">
        <a class="btn" href="{{ auth()->check() ? route('app.overview') : route('login') }}" data-mag>Launch Control Center <span class="ar">→</span></a>
        <a class="btn g" href="#how">Watch it run</a>
      </div>
    </div>
  </section>

  <footer class="k-foot k3-s3 k3-f4">
    <div class="k-wrap">
      <div style="display:flex;justify-content:center;align-items:center;gap:12px;margin-bottom:14px">
        <img src="{{ asset('images/q4i-logo-white-sm.png') }}" alt="Q4 International" style="height:40px;width:auto">
      </div>
      <p>Q4I Growth — Autonomous Revenue &amp; WhatsApp Sales Closer OS.</p>
      <nav>
        <a href="#how">How it works</a>
        <a href="#agents">Agents</a>
        <a href="#try">Try it</a>
        <a href="#price">Pricing</a>
        <a href="https://q4iltd.com" target="_blank">q4iltd.com</a>
        <a href="https://pay.q4iltd.com/social-commerce" target="_blank">Social Commerce</a>
        <a href="https://eventio.website" target="_blank">Eventio</a>
      </nav>
      <div class="k-so">
        <a href="{{ route('login') }}" aria-label="Chat"><svg class="k-ic"><use href="#i-chat"/></svg></a>
        <a href="https://q4iltd.com" target="_blank" aria-label="Web"><svg class="k-ic"><use href="#i-globe"/></svg></a>
      </div>
      <div class="k3-f4b">© 2026 Q4I Growth · Q4 International Limited</div>
    </div>
  </footer>

  <script src="{{ asset('js/valtora-landing.js') }}"></script>
  <script src="{{ asset('assets/js/kit.js') }}"></script>
</body>
</html>
