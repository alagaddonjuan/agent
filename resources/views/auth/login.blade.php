<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign In — Valtora Control Center</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Instrument+Serif:ital@0;1&family=Geist+Mono:wght@400;500&display=swap">
  <link rel="stylesheet" href="{{ asset('css/valtora-theme.css') }}">
</head>
<body class="v-auth-page">
  <canvas id="fx-login" class="v-fx-bg"></canvas>

  <!-- Subtle radial Q4I vignette -->
  <div style="position:fixed;inset:0;pointer-events:none;z-index:0;background:radial-gradient(60% 45% at 50% 10%, rgba(8,120,248,.16), transparent 70%), radial-gradient(45% 40% at 85% 88%, rgba(109,94,247,.14), transparent 70%)"></div>

  <!-- Floating Kora-style glass micro-cards -->
  <div class="v-auth-fl f1">
    <div class="ic-box">✦</div>
    <div><b>Gemini 3.6 Flash</b><span>Objection closer active · 2.4s</span></div>
  </div>
  <div class="v-auth-fl f2">
    <div class="ic-box" style="background:linear-gradient(135deg,#10B981,#22C7F8);color:#04111f">●</div>
    <div><b>WhatsApp Cloud Ready</b><span>Dedicated growth WABA pacing</span></div>
  </div>

  <div style="width:100%;max-width:430px;position:relative;z-index:3" class="rv">
    <div style="text-align:center;margin-bottom:24px">
      <a class="v-brand" href="{{ route('landing') }}" style="justify-content:center;font-size:24px">
        <span class="v-brand-mark" style="width:40px;height:40px">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#F8FAFC" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2L21 11L12 20L3 11Z"/><circle cx="12" cy="11" r="2.4" fill="#22C7F8" stroke="none"/></svg>
        </span>
        <span>valtora</span>
      </a>
      <p class="text-mute mt-1" style="font-size:13.5px">Q4I Autonomous Revenue &amp; <span class="it text-cyan" style="font-size:16px">Closer</span> OS</p>
    </div>

    <div class="v-auth-card">
      <h1 style="font-size:22px;font-weight:600;letter-spacing:-.025em;margin-bottom:6px">Sign in to <span class="it text-cyan" style="font-weight:400;font-size:25px">Control Center</span></h1>
      <p class="text-mute mb-3" style="font-size:13px">Manage workspaces, Gemini closer playbooks, approvals &amp; webhooks.</p>

      @if($errors->any())
        <div class="v-alert error">{{ $errors->first() }}</div>
      @endif

      <form method="POST" action="{{ route('login.attempt') }}">
        @csrf
        <div class="v-field">
          <label class="v-label" for="email">Work Email</label>
          <input class="v-input" id="email" type="email" name="email" value="{{ old('email', app()->environment('local') ? 'admin@q4iltd.com' : '') }}" placeholder="you@q4iltd.com" required autofocus>
        </div>
        <div class="v-field">
          <label class="v-label" for="password">Password</label>
          <input class="v-input" id="password" type="password" name="password" value="{{ app()->environment('local') ? 'Valtora@2026' : '' }}" placeholder="Enter your password" required>
        </div>
        <label class="flex items-center gap-2 mb-3" style="font-size:12.5px;color:var(--v-mute);cursor:pointer">
          <input type="checkbox" name="remember" checked> Keep me signed in
        </label>
        <button class="v-btn ai" style="width:100%" type="submit" data-mag>Enter Control Center <span class="ar">→</span></button>
      </form>

      @if(app()->environment('local'))
        <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--v-line);font-size:12px;color:var(--v-dim)">
          Seeded local demo login: <code style="color:var(--v-cyan)">admin@q4iltd.com</code> / <code style="color:var(--v-cyan)">Valtora@2026</code>
        </div>
      @else
        <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--v-line);font-size:12px;color:var(--v-dim);display:flex;justify-content:space-between">
          <span>Protected by Q4I Auth</span>
          <a href="{{ route('landing') }}" style="color:var(--v-cyan)">← Back to Valtora</a>
        </div>
      @endif
    </div>
  </div>

  <script src="{{ asset('js/valtora-fx.js') }}"></script>
</body>
</html>
