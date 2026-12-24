<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign In — Valtora Control Center</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500&display=swap">
  <link rel="stylesheet" href="{{ asset('css/valtora-theme.css') }}">
</head>
<body style="min-height:100vh;display:grid;place-items:center;padding:24px;background:radial-gradient(600px 380px at 50% 10%, rgba(8,120,248,.22), transparent 70%), radial-gradient(480px 300px at 85% 90%, rgba(109,94,247,.16), transparent 70%), var(--v-bg);">
  <div style="width:100%;max-width:420px">
    <div style="text-align:center;margin-bottom:24px">
      <a class="v-brand" href="{{ route('landing') }}" style="justify-content:center;font-size:22px">
        <span class="v-brand-mark" style="width:38px;height:38px">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#F8FAFC" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2L21 11L12 20L3 11Z"/><circle cx="12" cy="11" r="2.4" fill="#22C7F8" stroke="none"/></svg>
        </span>
        <span>valtora</span>
      </a>
      <p class="text-mute mt-1" style="font-size:13.5px">Q4I Autonomous Revenue &amp; Closer OS</p>
    </div>

    <div class="v-card" style="padding:28px">
      <h1 style="font-size:20px;font-weight:600;letter-spacing:-.02em;margin-bottom:6px">Sign in to Control Center</h1>
      <p class="text-mute mb-3" style="font-size:13px">Manage tenants, Gemini closer playbooks, approvals &amp; webhooks.</p>

      @if($errors->any())
        <div class="v-alert error">{{ $errors->first() }}</div>
      @endif

      <form method="POST" action="{{ route('login.attempt') }}">
        @csrf
        <div class="v-field">
          <label class="v-label" for="email">Work Email</label>
          <input class="v-input" id="email" type="email" name="email" value="{{ old('email', 'admin@q4iltd.com') }}" required autofocus>
        </div>
        <div class="v-field">
          <label class="v-label" for="password">Password</label>
          <input class="v-input" id="password" type="password" name="password" value="Valtora@2026" required>
        </div>
        <label class="flex items-center gap-2 mb-3" style="font-size:12.5px;color:var(--v-mute);cursor:pointer">
          <input type="checkbox" name="remember" checked> Keep me signed in
        </label>
        <button class="v-btn" style="width:100%" type="submit">Enter Control Center →</button>
      </form>

      <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--v-line);font-size:12px;color:var(--v-dim)">
        Seeded local demo login: <code style="color:var(--v-cyan)">admin@q4iltd.com</code> / <code style="color:var(--v-cyan)">Valtora@2026</code>
      </div>
    </div>
  </div>
</body>
</html>
