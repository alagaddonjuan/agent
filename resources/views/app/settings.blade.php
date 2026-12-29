@extends('layouts.app')
@section('title', 'Workspaces & API')
@section('heading')
  Workspaces &amp; <span class="it">API</span> Keys
@endsection
@section('subheading', 'Configure Global Q4I Defaults once for all products, or override individual workspaces for future CRM clients')

@section('content')
  <div class="flex items-center justify-between flex-wrap gap-3 mb-3 rv">
    <div class="v-tabs">
      <a href="{{ route('app.settings', ['scope' => 'global']) }}" class="{{ ($scope ?? 'global') === 'global' ? 'active' : '' }}">Global Q4I Defaults (All Workspaces)</a>
      <a href="{{ route('app.settings', ['scope' => 'workspace']) }}" class="{{ ($scope ?? 'global') === 'workspace' ? 'active' : '' }}">{{ $activeTenant->name }} Overrides</a>
    </div>
    <span class="v-badge {{ ($promoWindowOpen ?? true) ? 'live' : 'sandbox' }}">
      Promo Window (8AM–8PM WAT): {{ ($promoWindowOpen ?? true) ? 'OPEN' : 'HOLD → ' . ($nextPromoWindow ?? '08:05 WAT') }}
    </span>
  </div>

  <div class="v-grid-2">
    @if(($scope ?? 'global') === 'global')
      <div class="v-card rv">
        <div class="v-card-hd">
          <div>
            <h3>Global Q4I Platform Defaults</h3>
            <span class="mono">Applies automatically to Social Commerce, Eventio &amp; every new workspace</span>
          </div>
          <span class="v-badge live">Shared</span>
        </div>

        <form method="POST" action="{{ route('app.settings.global') }}">
          @csrf

          <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:6px 0 10px">
            <span class="mono" style="color:#c4b5fd">✦ Q4I Neural Engine (Admin-Only Shared Key)</span>
          </div>
          <div class="v-grid-equal" style="gap:12px">
            <div class="v-field"><label class="v-label">Default Fast Closer Profile</label>
              <select class="v-select" name="ai_model_fast">
                <option value="gemini-3.6-flash" {{ $globalSettings->ai_model_fast === 'gemini-3.6-flash' ? 'selected' : '' }}>Q4I Fast Core (Low Latency)</option>
                <option value="gemini-3.5-flash-lite" {{ $globalSettings->ai_model_fast === 'gemini-3.5-flash-lite' ? 'selected' : '' }}>Q4I Lite Core (High Volume)</option>
                <option value="gemini-4-hydrogen" {{ $globalSettings->ai_model_fast === 'gemini-4-hydrogen' ? 'selected' : '' }}>Q4I Deep Core (Complex Deals)</option>
              </select>
            </div>
            <div class="v-field"><label class="v-label">Default Scoring Profile</label>
              <select class="v-select" name="ai_model_reasoning">
                <option value="gemini-3.6-flash" {{ $globalSettings->ai_model_reasoning === 'gemini-3.6-flash' ? 'selected' : '' }}>Q4I Reasoning Core</option>
                <option value="gemini-4-hydrogen" {{ $globalSettings->ai_model_reasoning === 'gemini-4-hydrogen' ? 'selected' : '' }}>Q4I Deep Core</option>
                <option value="gemini-3.5-flash-lite" {{ $globalSettings->ai_model_reasoning === 'gemini-3.5-flash-lite' ? 'selected' : '' }}>Q4I Lite Core</option>
              </select>
            </div>
          </div>
          <div class="v-field">
            <label class="v-label">Global Upstream Engine API Key (encrypted — shared across all Q4I apps)</label>
            <input class="v-input" type="password" name="gemini_api_key" placeholder="{{ $globalSettings->gemini_api_key ? '•••••••• Saved (encrypted)' : 'Paste your provider API key once here' }}">
          </div>

          <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px">
            <span class="mono" style="color:var(--v-warning)">Africa's Talking Global SMS (Dual Sender ID)</span>
          </div>
          <div class="v-grid-equal" style="gap:12px">
            <div class="v-field"><label class="v-label">Username</label><input class="v-input" name="at_username" value="{{ old('at_username', $globalSettings->at_username ?: 'q4gl-ml') }}" placeholder="q4gl-ml"></div>
            <div class="v-field"><label class="v-label">API Endpoint</label><input class="v-input" type="url" name="at_api_url" value="{{ old('at_api_url', $globalSettings->at_api_url ?: 'https://api.africastalking.com/version1/messaging') }}"></div>
            <div class="v-field"><label class="v-label">Transactional Sender ID (24/7)</label><input class="v-input" name="at_sender_transactional" value="{{ old('at_sender_transactional', $globalSettings->at_sender_transactional) }}" placeholder="e.g. Q4I-TXN"></div>
            <div class="v-field"><label class="v-label">Promotional Sender ID (8AM–8PM WAT)</label><input class="v-input" name="at_sender_promotional" value="{{ old('at_sender_promotional', $globalSettings->at_sender_promotional) }}" placeholder="e.g. Q4I-PROMO"></div>
          </div>
          <div class="v-field">
            <label class="v-label">Global Africa's Talking API Key (encrypted)</label>
            <input class="v-input" type="password" name="at_api_key" placeholder="{{ $globalSettings->at_api_key ? '•••••••• Saved (encrypted)' : 'Paste your Africa\'s Talking API key once here' }}">
          </div>

          <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px">
            <span class="mono" style="color:var(--v-success)">Global Meta WhatsApp Business Cloud API Defaults</span>
          </div>
          <div class="v-grid-equal" style="gap:12px">
            <div class="v-field"><label class="v-label">Default Phone Number ID</label><input class="v-input" name="whatsapp_phone_number_id" value="{{ old('whatsapp_phone_number_id', $globalSettings->whatsapp_phone_number_id) }}" placeholder="Meta phone_number_id"></div>
            <div class="v-field"><label class="v-label">Default WABA ID</label><input class="v-input" name="whatsapp_waba_id" value="{{ old('whatsapp_waba_id', $globalSettings->whatsapp_waba_id) }}" placeholder="WhatsApp Business Account ID"></div>
            <div class="v-field"><label class="v-label">Default Display Number</label><input class="v-input" name="whatsapp_display_number" value="{{ old('whatsapp_display_number', $globalSettings->whatsapp_display_number ?: '+2349045936806') }}"></div>
            <div class="v-field"><label class="v-label">Global Verify Token</label><input class="v-input" name="whatsapp_verify_token" value="{{ old('whatsapp_verify_token', $globalSettings->whatsapp_verify_token ?: 'q4i_global_verify_2026') }}"></div>
          </div>
          <div class="v-field">
            <label class="v-label">Global Meta Access Token (encrypted)</label>
            <input class="v-input" type="password" name="whatsapp_access_token" placeholder="{{ $globalSettings->whatsapp_access_token ? '•••••••• Saved (encrypted)' : 'EAAG... permanent system user token' }}">
          </div>

          <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px">
            <span class="mono" style="color:var(--v-cyan)">Lead Discovery Engine (Optional Google Places API)</span>
          </div>
          <div class="v-field">
            <label class="v-label">Google Places API Key (encrypted — optional; Live Web Search works immediately with your Engine Key)</label>
            <input class="v-input" type="password" name="google_places_api_key" placeholder="{{ $globalSettings->google_places_api_key ? '•••••••• Saved (encrypted)' : 'AIza... optional Google Places (New) API key' }}">
          </div>
          <div class="v-field">
            <label class="v-label">Apify API Token (encrypted — optional; imports real Instagram &amp; TikTok post photos into /p/ storefronts)</label>
            <input class="v-input" type="password" name="apify_api_token" placeholder="{{ $globalSettings->apify_api_token ? '•••••••• Saved (encrypted)' : 'apify_api_... optional token for social photo import' }}">
          </div>
          <div class="flex gap-4 flex-wrap mb-3" style="font-size:12.5px">
            <label class="flex items-center gap-2 text-mute"><input type="checkbox" name="auto_discovery_enabled" value="1" {{ $globalSettings->auto_discovery_enabled ? 'checked' : '' }}> Enable daily automated discovery</label>
            <label class="flex items-center gap-2 text-mute"><input type="checkbox" name="auto_followup_enabled" value="1" {{ $globalSettings->auto_followup_enabled ? 'checked' : '' }}> Enable +2h/+24h/+72h follow-ups</label>
          </div>

          <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px">
            <span class="mono" style="color:var(--v-cyan)">2-Way Email Reply Closer (IMAP Inbox Polling)</span>
          </div>
          <div class="v-grid-equal" style="gap:12px">
            <div class="v-field"><label class="v-label">IMAP Host</label><input class="v-input" name="imap_host" value="{{ old('imap_host', $globalSettings->imap_host) }}" placeholder="mail.q4iltd.com or imap.gmail.com"></div>
            <div class="v-field"><label class="v-label">Port / Encryption</label>
              <div class="flex gap-2">
                <input class="v-input" style="width:90px" type="number" name="imap_port" value="{{ old('imap_port', $globalSettings->imap_port ?: 993) }}">
                <select class="v-select" name="imap_encryption">
                  <option value="ssl" {{ ($globalSettings->imap_encryption ?: 'ssl') === 'ssl' ? 'selected' : '' }}>SSL (993)</option>
                  <option value="tls" {{ $globalSettings->imap_encryption === 'tls' ? 'selected' : '' }}>TLS (143)</option>
                  <option value="none" {{ $globalSettings->imap_encryption === 'none' ? 'selected' : '' }}>None</option>
                </select>
              </div>
            </div>
            <div class="v-field"><label class="v-label">IMAP Username / Email</label><input class="v-input" name="imap_username" value="{{ old('imap_username', $globalSettings->imap_username) }}" placeholder="hello@q4iltd.com"></div>
            <div class="v-field"><label class="v-label">IMAP Password (encrypted)</label><input class="v-input" type="password" name="imap_password" placeholder="{{ $globalSettings->imap_password ? '•••••••• Saved (encrypted)' : 'Mailbox / app password' }}"></div>
          </div>
          <div class="flex gap-4 flex-wrap mb-3" style="font-size:12.5px">
            <label class="flex items-center gap-2 text-mute"><input type="checkbox" name="email_auto_reply_enabled" value="1" {{ $globalSettings->email_auto_reply_enabled ? 'checked' : '' }}> Auto-reply to matching prospect emails via Q4I Closer (cancels follow-ups automatically)</label>
          </div>

          <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px">
            <span class="mono" style="color:var(--v-cyan)">Global Founder Daily Progress Alerts</span>
          </div>
          <div class="v-grid-equal" style="gap:12px">
            <div class="v-field"><label class="v-label">Alert WhatsApp / SMS Phone</label><input class="v-input" name="founder_alert_phone" value="{{ old('founder_alert_phone', $globalSettings->founder_alert_phone) }}" placeholder="+23480..."></div>
            <div class="v-field"><label class="v-label">Alert Email</label><input class="v-input" type="email" name="founder_alert_email" value="{{ old('founder_alert_email', $globalSettings->founder_alert_email) }}" placeholder="founder@q4iltd.com"></div>
          </div>

          <button class="v-btn" type="submit" data-mag>Save Global Q4I Defaults</button>
        </form>
      </div>
    @else
      <div class="v-card rv">
        <div class="v-card-hd">
          <div>
            <h3>{{ $activeTenant->name }} — Workspace Overrides</h3>
            <span class="mono">Leave any API field blank to inherit from Global Q4I Defaults</span>
          </div>
          <span class="v-badge {{ $activeTenant->status === 'live' ? 'live' : 'sandbox' }}">{{ strtoupper($activeTenant->status) }}</span>
        </div>

        <form method="POST" action="{{ route('app.settings.update') }}">
          @csrf
          <div class="v-grid-equal" style="gap:12px">
            <div class="v-field"><label class="v-label">Workspace Name</label><input class="v-input" name="name" value="{{ old('name', $activeTenant->name) }}" required></div>
            <div class="v-field"><label class="v-label">Product URL</label><input class="v-input" type="url" name="product_url" value="{{ old('product_url', $activeTenant->product_url) }}" required></div>
            <div class="v-field"><label class="v-label">Status</label>
              <select class="v-select" name="status">
                <option value="live" {{ $activeTenant->status === 'live' ? 'selected' : '' }}>Live</option>
                <option value="sandbox" {{ $activeTenant->status === 'sandbox' ? 'selected' : '' }}>Sandbox</option>
                <option value="paused" {{ $activeTenant->status === 'paused' ? 'selected' : '' }}>Paused</option>
              </select>
            </div>
            <div class="v-field"><label class="v-label">Currency / Daily Cap</label>
              <div class="flex gap-2">
                <input class="v-input" style="width:90px" name="currency" value="{{ old('currency', $activeTenant->currency) }}" required>
                <input class="v-input" type="number" name="daily_outbound_cap" value="{{ old('daily_outbound_cap', $activeTenant->daily_outbound_cap) }}" min="1" max="1000" required>
              </div>
            </div>
          </div>

          <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px" class="flex items-center justify-between">
            <span class="mono" style="color:#c4b5fd">✦ Q4I Neural Engine Override</span>
            <span class="v-badge {{ $activeTenant->gemini_api_key ? 'ai' : 'cyan' }}" style="font-size:10px">{{ $activeTenant->gemini_api_key ? 'Custom Key' : 'Inheriting Global' }}</span>
          </div>
          <div class="v-grid-equal" style="gap:12px">
            <div class="v-field"><label class="v-label">Fast Closer Profile</label>
              <select class="v-select" name="ai_model_fast">
                <option value="gemini-3.6-flash" {{ $activeTenant->ai_model_fast === 'gemini-3.6-flash' ? 'selected' : '' }}>Q4I Fast Core</option>
                <option value="gemini-3.5-flash-lite" {{ $activeTenant->ai_model_fast === 'gemini-3.5-flash-lite' ? 'selected' : '' }}>Q4I Lite Core</option>
                <option value="gemini-4-hydrogen" {{ $activeTenant->ai_model_fast === 'gemini-4-hydrogen' ? 'selected' : '' }}>Q4I Deep Core</option>
              </select>
            </div>
            <div class="v-field"><label class="v-label">Scoring Profile</label>
              <select class="v-select" name="ai_model_reasoning">
                <option value="gemini-3.6-flash" {{ $activeTenant->ai_model_reasoning === 'gemini-3.6-flash' ? 'selected' : '' }}>Q4I Reasoning Core</option>
                <option value="gemini-4-hydrogen" {{ $activeTenant->ai_model_reasoning === 'gemini-4-hydrogen' ? 'selected' : '' }}>Q4I Deep Core</option>
                <option value="gemini-3.5-flash-lite" {{ $activeTenant->ai_model_reasoning === 'gemini-3.5-flash-lite' ? 'selected' : '' }}>Q4I Lite Core</option>
              </select>
            </div>
          </div>
          <div class="v-field">
            <label class="v-label">Custom Engine API Key (optional)</label>
            <input class="v-input" type="password" name="gemini_api_key" placeholder="{{ $activeTenant->gemini_api_key ? '•••••••• Custom override saved' : 'Leave blank to inherit Global Q4I key' }}">
          </div>

          <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px" class="flex items-center justify-between">
            <span class="mono" style="color:var(--v-warning)">Africa's Talking Override</span>
            <span class="v-badge {{ $activeTenant->sender_api_key ? 'sandbox' : 'cyan' }}" style="font-size:10px">{{ $activeTenant->sender_api_key ? 'Custom Key' : 'Inheriting Global' }}</span>
          </div>
          <div class="v-grid-equal" style="gap:12px">
            <div class="v-field"><label class="v-label">Username Override</label><input class="v-input" name="at_username" value="{{ old('at_username', $activeTenant->at_username) }}" placeholder="Inherits: {{ $globalSettings->at_username ?: 'q4gl-ml' }}"></div>
            <div class="v-field"><label class="v-label">API Endpoint Override</label><input class="v-input" type="url" name="sender_api_url" value="{{ old('sender_api_url', $activeTenant->sender_api_url) }}" placeholder="Inherits Global URL"></div>
            <div class="v-field"><label class="v-label">Transactional Sender ID</label><input class="v-input" name="at_sender_transactional" value="{{ old('at_sender_transactional', $activeTenant->at_sender_transactional) }}" placeholder="Inherits: {{ $globalSettings->at_sender_transactional ?: '(default)' }}"></div>
            <div class="v-field"><label class="v-label">Promotional Sender ID</label><input class="v-input" name="at_sender_promotional" value="{{ old('at_sender_promotional', $activeTenant->at_sender_promotional) }}" placeholder="Inherits: {{ $globalSettings->at_sender_promotional ?: '(default)' }}"></div>
          </div>
          <div class="v-field">
            <label class="v-label">Custom Africa's Talking API Key (optional)</label>
            <input class="v-input" type="password" name="sender_api_key" placeholder="{{ $activeTenant->sender_api_key ? '•••••••• Custom override saved' : 'Leave blank to inherit Global AT key' }}">
          </div>

          <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px" class="flex items-center justify-between">
            <span class="mono" style="color:var(--v-success)">Meta WhatsApp Override</span>
            <span class="v-badge {{ $activeTenant->whatsapp_phone_number_id ? 'live' : 'cyan' }}" style="font-size:10px">{{ $activeTenant->whatsapp_phone_number_id ? 'Custom Number' : 'Inheriting Global' }}</span>
          </div>
          <div class="v-grid-equal" style="gap:12px">
            <div class="v-field"><label class="v-label">Phone Number ID</label><input class="v-input" name="whatsapp_phone_number_id" value="{{ old('whatsapp_phone_number_id', $activeTenant->whatsapp_phone_number_id) }}" placeholder="Inherits Global"></div>
            <div class="v-field"><label class="v-label">WABA ID</label><input class="v-input" name="whatsapp_waba_id" value="{{ old('whatsapp_waba_id', $activeTenant->whatsapp_waba_id) }}" placeholder="Inherits Global"></div>
            <div class="v-field"><label class="v-label">Display Number</label><input class="v-input" name="whatsapp_display_number" value="{{ old('whatsapp_display_number', $activeTenant->whatsapp_display_number) }}" placeholder="Inherits: {{ $globalSettings->whatsapp_display_number }}"></div>
            <div class="v-field"><label class="v-label">Verify Token</label><input class="v-input" name="whatsapp_verify_token" value="{{ old('whatsapp_verify_token', $activeTenant->whatsapp_verify_token) }}"></div>
          </div>
          <div class="v-field">
            <label class="v-label">Custom Meta Access Token (optional)</label>
            <input class="v-input" type="password" name="whatsapp_access_token" placeholder="{{ $activeTenant->whatsapp_access_token ? '•••••••• Custom override saved' : 'Leave blank to inherit Global token' }}">
          </div>

          <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px">
            <span class="mono" style="color:var(--v-cyan)">Autonomous Discovery &amp; Follow-Up Cadence</span>
          </div>
          <div class="v-grid-equal" style="gap:12px">
            <div class="v-field">
              <label class="v-label">Discovery Niches (comma-separated)</label>
              <input class="v-input" name="discovery_queries_csv" value="{{ old('discovery_queries_csv', implode(', ', $activeTenant->effectiveDiscoveryQueries())) }}">
            </div>
            <div class="v-field">
              <label class="v-label">Target Cities / Regions / Countries (comma-separated)</label>
              <input class="v-input" name="discovery_cities_csv" value="{{ old('discovery_cities_csv', implode(', ', $activeTenant->effectiveDiscoveryCities())) }}" placeholder="Lagos, Nigeria, Abuja, Nigeria, Accra, Ghana">
            </div>
          </div>
          <div class="v-grid-equal" style="gap:12px;align-items:center">
            <div class="v-field">
              <label class="v-label">Daily Auto-Discovery Batch Size (1–20)</label>
              <input class="v-input" type="number" name="discovery_batch_size" min="1" max="20" value="{{ old('discovery_batch_size', $activeTenant->effectiveDiscoveryBatchSize()) }}">
            </div>
            <div class="v-field">
              <label class="v-label">Follow-Up Delivery Mode</label>
              <select class="v-select" name="followup_mode">
                <option value="approval_queue" {{ ($activeTenant->followup_mode ?? 'approval_queue') === 'approval_queue' ? 'selected' : '' }}>Approval Queue (Safe HITL Review)</option>
                <option value="auto_dispatch" {{ ($activeTenant->followup_mode ?? '') === 'auto_dispatch' ? 'selected' : '' }}>Auto-Dispatch (Hands-Free)</option>
              </select>
            </div>
          </div>
          <div class="v-field">
            <label class="v-label">Proactive Outreach Playbook (A/B Experiment Mode)</label>
            <select class="v-select" name="outreach_strategy">
              <option value="ab_auto" {{ ($activeTenant->outreach_strategy ?? 'ab_auto') === 'ab_auto' ? 'selected' : '' }}>Auto A/B: Preview for Product Stores, Audit for Gaps (Recommended)</option>
              <option value="store_preview" {{ ($activeTenant->outreach_strategy ?? '') === 'store_preview' ? 'selected' : '' }}>Always Track A: Instant Store / Ticket Preview (/p/...)</option>
              <option value="tech_audit" {{ ($activeTenant->outreach_strategy ?? '') === 'tech_audit' ? 'selected' : '' }}>Always Track B: Conversion &amp; Tech Audit (/a/...)</option>
              <option value="standard" {{ ($activeTenant->outreach_strategy ?? '') === 'standard' ? 'selected' : '' }}>Standard Text Pitch (No Hosted Asset Page)</option>
            </select>
          </div>
          <div class="flex flex-col gap-2 mb-3" style="font-size:12.5px">
            <label class="flex items-center gap-2 text-mute"><input type="checkbox" name="auto_discovery_enabled" value="1" {{ $activeTenant->auto_discovery_enabled ? 'checked' : '' }}> Run daily auto-discovery cron for this workspace</label>
            <label class="flex items-center gap-2 text-mute"><input type="checkbox" name="auto_followup_enabled" value="1" {{ $activeTenant->auto_followup_enabled ? 'checked' : '' }}> Auto-enroll unclosed leads (+2h / +24h / +72h)</label>
            <label class="flex items-center gap-2 text-mute"><input type="checkbox" name="auto_dispatch_discovery" value="1" {{ $activeTenant->auto_dispatch_discovery ? 'checked' : '' }}> Hands-free auto-dispatch for newly hunted cold leads (SMS &amp; Email, skips Approval Queue)</label>
          </div>

          <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px">
            <span class="mono" style="color:var(--v-cyan)">Founder Alert &amp; CRM Resale Overrides</span>
          </div>
          <div class="v-grid-equal" style="gap:12px">
            <div class="v-field"><label class="v-label">Alert Phone Override</label><input class="v-input" name="founder_alert_phone" value="{{ old('founder_alert_phone', $activeTenant->founder_alert_phone) }}" placeholder="Inherits: {{ $globalSettings->founder_alert_phone ?: '(unset)' }}"></div>
            <div class="v-field"><label class="v-label">Alert Email Override</label><input class="v-input" type="email" name="founder_alert_email" value="{{ old('founder_alert_email', $activeTenant->founder_alert_email) }}" placeholder="Inherits: {{ $globalSettings->founder_alert_email ?: '(unset)' }}"></div>
            <div class="v-field"><label class="v-label">External CRM Tenant ID</label><input class="v-input" name="external_crm_id" value="{{ old('external_crm_id', $activeTenant->external_crm_id) }}"></div>
            <div class="v-field"><label class="v-label">Monthly AaaS Fee (₦)</label><input class="v-input" type="number" step="0.01" name="monthly_price_ngn" value="{{ old('monthly_price_ngn', $activeTenant->monthly_price_ngn) }}"></div>
          </div>

          <button class="v-btn" type="submit" data-mag>Save {{ $activeTenant->name }} Overrides</button>
        </form>
      </div>
    @endif

    <div>
      <div class="v-card mb-3 rv">
        <div class="v-card-hd"><h3>Live Diagnostics: Test SMS &amp; Email</h3><span class="v-badge cyan">Verify Wiring</span></div>
        <form method="POST" action="{{ route('app.settings.test-sms') }}" class="mb-3">
          @csrf
          <label class="v-label">Test Africa's Talking SMS (uses {{ $activeTenant->sender_api_key ? 'workspace override' : 'Global Default' }})</label>
          <div class="flex gap-2 flex-wrap">
            <input class="v-input" style="flex:1;min-width:130px" name="phone" placeholder="0803... or +234..." required>
            <select class="v-select" style="width:135px" name="sms_type">
              <option value="transactional">Transactional</option>
              <option value="promotional">Promotional</option>
            </select>
            <button class="v-btn ghost sm" type="submit">Send Test</button>
          </div>
        </form>
        <form method="POST" action="{{ route('app.settings.test-email') }}">
          @csrf
          <label class="v-label">Test Branded HTML Email (MailBaby <code>127.0.0.1:25</code>)</label>
          <div class="flex gap-2 flex-wrap mb-2">
            <input class="v-input" style="flex:1;min-width:150px" type="email" name="email" placeholder="you@q4iltd.com" required>
            <select class="v-select" style="width:148px" name="template">
              <option value="outreach">Customer Pitch</option>
              <option value="digest">Founder Digest</option>
            </select>
            <button class="v-btn ghost sm" type="submit">Send Test</button>
          </div>
          <div class="flex gap-2 flex-wrap">
            <a class="v-btn ghost xs" href="{{ route('app.settings.email-preview', ['type' => 'outreach']) }}" target="_blank">Preview Pitch ↗</a>
            <a class="v-btn ghost xs" href="{{ route('app.settings.email-preview', ['type' => 'digest']) }}" target="_blank">Preview Digest ↗</a>
          </div>
        </form>
      </div>

      <div class="v-card mb-3 rv">
        <div class="v-card-hd"><h3>Create New Workspace</h3><span class="v-badge cyan">Multi-Tenant AaaS</span></div>
        <p class="text-mute mb-3" style="font-size:13px">New workspaces automatically inherit all <strong>Global Q4I Defaults</strong> until overridden.</p>
        <form method="POST" action="{{ route('app.tenants.store') }}">
          @csrf
          <div class="v-field"><label class="v-label">Workspace Name *</label><input class="v-input" name="name" placeholder="e.g. Q4I Hosting" required></div>
          <div class="v-field"><label class="v-label">Slug (optional)</label><input class="v-input" name="slug" placeholder="e.g. hosting"></div>
          <div class="v-field"><label class="v-label">Product Website URL *</label><input class="v-input" type="url" name="product_url" placeholder="https://host.q4iltd.com" required></div>
          <div class="v-field"><label class="v-label">Monthly Price (₦)</label><input class="v-input" type="number" name="monthly_price_ngn" value="75000"></div>
          <div class="v-field"><label class="v-label">External CRM ID</label><input class="v-input" name="external_crm_id" placeholder="crm_client_..."></div>
          <label class="flex items-center gap-2 text-mute mb-3" style="font-size:12.5px"><input type="checkbox" name="auto_study" value="1" checked> Auto-study website URL &amp; populate Product Brain automatically</label>
          <button class="v-btn ai" style="width:100%" type="submit" data-mag>+ Provision Workspace</button>
        </form>
      </div>

      <div class="v-card mb-3 rv">
        <div class="v-card-hd"><h3>Go Live: Clear Demo Data</h3><span class="v-badge danger">Production Reset</span></div>
        <p class="text-mute mb-3" style="font-size:13px">Wipes sample leads, threads, approvals, webhooks &amp; demo revenue for <strong>{{ $activeTenant->name }}</strong> while keeping your Product Brain &amp; API keys untouched.</p>
        <form method="POST" action="{{ route('app.settings.reset-demo') }}" onsubmit="return confirm('Clear ALL demo leads, conversations, webhooks, and sample revenue for {{ $activeTenant->name }}?')">
          @csrf
          <button class="v-btn danger sm" style="width:100%" type="submit">Reset Demo Data &amp; Start Clean</button>
        </form>
      </div>

      <div class="v-card rv">
        <div class="v-card-hd"><h3>CRM Provisioning API</h3></div>
        <p class="text-mute mb-2" style="font-size:12.5px">Header: <code>Authorization: Bearer {{ config('valtora.crm_api_token') }}</code></p>
        <div class="v-code">GET  {{ url('/api/v1/crm/tenants') }}
POST {{ url('/api/v1/crm/tenants') }}
GET  {{ url('/api/v1/crm/tenants/' . $activeTenant->slug . '/summary') }}

Meta WhatsApp Webhook Callback:
{{ url('/api/v1/whatsapp/webhook') }}

Daily Digest Cron:
php artisan q4i:founder-digest

Scheduled Promo SMS Cron (08:00–20:00 WAT):
php artisan q4i:dispatch-scheduled-sms

Follow-Up Cadence Cron (+2h / +24h / +72h):
php artisan q4i:run-followups

Daily Regional Lead Hunter Cron (uses each workspace's batch size):
php artisan q4i:discover-leads

2-Way Email Reply Closer Cron (every 5 mins):
php artisan q4i:poll-email-replies</div>
      </div>
    </div>
  </div>
@endsection
