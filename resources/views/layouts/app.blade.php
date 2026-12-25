<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title', 'Control Center') — Q4I Growth</title>
  <link rel="icon" type="image/png" href="{{ asset('images/q4i-logo-color.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Instrument+Serif:ital@0;1&family=Geist+Mono:wght@400;500&display=swap">
  <link rel="stylesheet" href="{{ asset('css/valtora-theme.css') }}">
</head>
<body>
  <canvas id="fx-app" class="v-fx-bg"></canvas>

  <div class="v-shell">
    <aside class="v-aside" id="vAside">
      <div class="flex items-center justify-between" style="padding:2px 4px">
        <a class="v-brand" href="{{ route('app.overview') }}" style="gap:9px">
          <img src="{{ asset('images/q4i-logo-white-sm.png') }}" alt="Q4 International" style="height:26px;width:auto;display:block">
          <span style="font-size:14px;color:var(--v-cyan);font-weight:600;letter-spacing:-.02em">Growth</span>
        </a>
        <span class="v-badge blue" style="font-size:9.5px;padding:2px 7px">OS</span>
      </div>

      <div class="v-tenant-box">
        <div class="flex items-center justify-between">
          <span class="mono" style="font-size:9.5px">Active Workspace</span>
          <span class="v-badge {{ $activeTenant->status === 'live' ? 'live' : 'sandbox' }}" style="padding:2px 7px;font-size:9.5px">
            <i class="pulse-dot"></i> {{ strtoupper($activeTenant->status) }}
          </span>
        </div>
        <form method="POST" action="{{ route('app.tenant.switch') }}">
          @csrf
          <select name="tenant_id" onchange="this.form.submit()" aria-label="Switch Workspace">
            @foreach($allTenants as $t)
              <option value="{{ $t->id }}" {{ $t->id === $activeTenant->id ? 'selected' : '' }}>
                {{ $t->name }} ({{ strtoupper($t->status) }})
              </option>
            @endforeach
          </select>
        </form>
      </div>

      <nav class="v-nav">
        <div class="v-nav-group">Command</div>
        <a href="{{ route('app.overview') }}" class="{{ request()->routeIs('app.overview') ? 'active' : '' }}">
          <svg viewBox="0 0 24 24"><path d="M3 12l9-9 9 9"/><path d="M5 10v10h14V10"/></svg>
          <span>Overview</span>
        </a>
        <a href="{{ route('app.activity') }}" class="{{ request()->routeIs('app.activity') ? 'active' : '' }}">
          <svg viewBox="0 0 24 24"><path d="M3 12h4l3-8 4 16 3-8h4"/></svg>
          <span>Live Activity</span>
        </a>

        <div class="v-nav-group">Operations</div>
        <a href="{{ route('app.leads') }}" class="{{ request()->routeIs('app.leads') ? 'active' : '' }}">
          <svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-4 3-6 7-6s7 2 7 6"/><path d="M17 11h5m-2.5-2.5v5"/></svg>
          <span>Leads &amp; Approvals</span>
          @if($navPendingApprovals > 0)
            <em class="warn">{{ $navPendingApprovals }}</em>
          @else
            <em>{{ $navLeadCount }}</em>
          @endif
        </a>
        <a href="{{ route('app.inbox') }}" class="{{ request()->routeIs('app.inbox') ? 'active' : '' }}">
          <svg viewBox="0 0 24 24"><path d="M4 5h16v11H9l-5 4z"/></svg>
          <span>WhatsApp Closer</span>
          @if($navEscalatedCount > 0)
            <em class="danger">{{ $navEscalatedCount }}</em>
          @endif
        </a>
        <a href="{{ route('app.brain') }}" class="{{ request()->routeIs('app.brain') ? 'active' : '' }}">
          <svg viewBox="0 0 24 24"><path d="M12 3a7 7 0 0 0-7 7c0 2.5 1.3 4.6 3.2 5.9V19h7.6v-3.1A7 7 0 0 0 12 3z"/><path d="M9 22h6"/></svg>
          <span>Product Brain</span>
        </a>

        <div class="v-nav-group">System</div>
        <a href="{{ route('app.webhooks') }}" class="{{ request()->routeIs('app.webhooks') ? 'active' : '' }}">
          <svg viewBox="0 0 24 24"><path d="M9 2v6M15 2v6M6 8h12v3a6 6 0 0 1-12 0zM12 17v5"/></svg>
          <span>Webhooks &amp; Widget</span>
        </a>
        <a href="{{ route('app.settings') }}" class="{{ request()->routeIs('app.settings') ? 'active' : '' }}">
          <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/></svg>
          <span>Workspaces &amp; API</span>
        </a>
      </nav>

      <div class="v-aside-foot">
        <div class="flex items-center justify-between mb-2">
          <span class="mono" style="font-size:9.5px">Q4I Neural Engine</span>
          <span class="v-badge {{ $activeTenant->isGeminiLive() ? 'live' : 'ai' }}" style="padding:2px 7px;font-size:9.5px">
            <i class="pulse-dot"></i> {{ $activeTenant->isGeminiLive() ? 'Live' : 'Ready' }}
          </span>
        </div>
        <div class="v-status-row">
          <span>WABA</span>
          <strong style="color:{{ $activeTenant->isWhatsAppLive() ? 'var(--v-success)' : 'var(--v-warning)' }}">{{ $activeTenant->isWhatsAppLive() ? 'Connected' : 'Simulated' }}</strong>
        </div>
        <div class="v-status-row">
          <span>Africa's Talking</span>
          <strong style="color:{{ $activeTenant->isSenderLive() ? 'var(--v-success)' : 'var(--v-warning)' }}">{{ $activeTenant->isSenderLive() ? 'Live SMS' : 'Pending' }}</strong>
        </div>
        <div class="v-status-row" style="margin-bottom:10px">
          <span>Promo Window</span>
          <strong style="color:{{ ($navPromoOpen ?? true) ? 'var(--v-cyan)' : 'var(--v-warning)' }}">{{ ($navPromoOpen ?? true) ? 'WAT Open' : 'Hold → 8:05' }}</strong>
        </div>
        <form method="POST" action="{{ route('logout') }}">
          @csrf
          <button type="submit" class="v-btn ghost xs" style="width:100%">Sign Out</button>
        </form>
      </div>
    </aside>

    <div class="v-main">
      <header class="v-topbar">
        <div class="flex items-center gap-3">
          <button class="v-menu-btn" type="button" onclick="Valtora.toggleSidebar()" aria-label="Menu">☰</button>
          <div>
            <h1>@yield('heading', 'Overview')</h1>
            <div class="text-mute" style="font-size:12.5px">@yield('subheading', $activeTenant->name . ' · ' . $activeTenant->product_url)</div>
          </div>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
          <a class="v-btn ghost sm" href="{{ $activeTenant->product_url }}" target="_blank" rel="noopener">Visit Site ↗</a>
          <a class="v-btn ghost sm" href="{{ route('landing') }}" target="_blank">Public Page</a>
          @yield('topbar_actions')
        </div>
      </header>

      <main class="v-content">
        @if(session('status'))
          <div class="v-alert rv">✓ {{ session('status') }}</div>
        @endif
        @if($errors->any())
          <div class="v-alert error rv">⚠ {{ $errors->first() }}</div>
        @endif

        @yield('content')
      </main>
    </div>
  </div>

  <script src="{{ asset('js/valtora.js') }}"></script>
  <script src="{{ asset('js/valtora-fx.js') }}"></script>
  @stack('scripts')
</body>
</html>
