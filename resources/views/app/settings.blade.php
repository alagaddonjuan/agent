@extends('layouts.app')
@section('title', 'Workspaces & API')
@section('heading')
  Workspaces &amp; <span class="it">API</span> Keys
@endsection
@section('subheading', 'Admin-only engine keys, Q4I Sender (SMS/Email), Meta WABA, Founder Progress Alerts & multi-tenant provisioning')

@section('content')
  <div class="v-grid-2">
    <div class="v-card rv">
      <div class="v-card-hd"><h3>{{ $activeTenant->name }} — Configuration</h3><span class="v-badge {{ $activeTenant->status === 'live' ? 'live' : 'sandbox' }}">{{ strtoupper($activeTenant->status) }}</span></div>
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

        <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px">
          <span class="mono" style="color:#c4b5fd">✦ Q4I Neural Engine (Admin-Only Provider Key)</span>
        </div>
        <div class="v-grid-equal" style="gap:12px">
          <div class="v-field"><label class="v-label">Real-Time Closer Profile</label>
            <select class="v-select" name="ai_model_fast">
              <option value="gemini-3.6-flash" {{ $activeTenant->ai_model_fast === 'gemini-3.6-flash' ? 'selected' : '' }}>Q4I Fast Core (Low Latency)</option>
              <option value="gemini-3.5-flash-lite" {{ $activeTenant->ai_model_fast === 'gemini-3.5-flash-lite' ? 'selected' : '' }}>Q4I Lite Core (High Volume)</option>
              <option value="gemini-4-hydrogen" {{ $activeTenant->ai_model_fast === 'gemini-4-hydrogen' ? 'selected' : '' }}>Q4I Deep Core (Complex Deals)</option>
            </select>
          </div>
          <div class="v-field"><label class="v-label">Signal Scoring Profile</label>
            <select class="v-select" name="ai_model_reasoning">
              <option value="gemini-3.6-flash" {{ $activeTenant->ai_model_reasoning === 'gemini-3.6-flash' ? 'selected' : '' }}>Q4I Reasoning Core</option>
              <option value="gemini-4-hydrogen" {{ $activeTenant->ai_model_reasoning === 'gemini-4-hydrogen' ? 'selected' : '' }}>Q4I Deep Core</option>
              <option value="gemini-3.5-flash-lite" {{ $activeTenant->ai_model_reasoning === 'gemini-3.5-flash-lite' ? 'selected' : '' }}>Q4I Lite Core</option>
            </select>
          </div>
        </div>
        <div class="v-field">
          <label class="v-label">Upstream Engine API Key (encrypted — hidden from public &amp; clients)</label>
          <input class="v-input" type="password" name="gemini_api_key" placeholder="{{ $activeTenant->gemini_api_key ? '•••••••• Saved (encrypted)' : 'Paste provider API key (or set GEMINI_API_KEY in .env)' }}">
        </div>

        <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px">
          <span class="mono" style="color:var(--v-success)">Meta WhatsApp Business Cloud API (Dedicated Growth Number)</span>
        </div>
        <div class="v-grid-equal" style="gap:12px">
          <div class="v-field"><label class="v-label">Phone Number ID</label><input class="v-input" name="whatsapp_phone_number_id" value="{{ old('whatsapp_phone_number_id', $activeTenant->whatsapp_phone_number_id) }}" placeholder="Meta phone_number_id"></div>
          <div class="v-field"><label class="v-label">WABA ID</label><input class="v-input" name="whatsapp_waba_id" value="{{ old('whatsapp_waba_id', $activeTenant->whatsapp_waba_id) }}" placeholder="WhatsApp Business Account ID"></div>
          <div class="v-field"><label class="v-label">Display WhatsApp Number</label><input class="v-input" name="whatsapp_display_number" value="{{ old('whatsapp_display_number', $activeTenant->whatsapp_display_number) }}" placeholder="+2349045936806"></div>
          <div class="v-field"><label class="v-label">Webhook Verify Token</label><input class="v-input" name="whatsapp_verify_token" value="{{ old('whatsapp_verify_token', $activeTenant->whatsapp_verify_token) }}"></div>
        </div>
        <div class="v-field">
          <label class="v-label">Meta Access Token (encrypted)</label>
          <input class="v-input" type="password" name="whatsapp_access_token" placeholder="{{ $activeTenant->whatsapp_access_token ? '•••••••• Saved (encrypted)' : 'EAAG... permanent system user token' }}">
        </div>

        <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px">
          <span class="mono" style="color:var(--v-warning)">Q4I Sender Gateway (sender.q4iltd.com SMS / Outbound)</span>
        </div>
        <div class="v-grid-equal" style="gap:12px">
          <div class="v-field"><label class="v-label">SMS API Endpoint</label><input class="v-input" type="url" name="sender_api_url" value="{{ old('sender_api_url', $activeTenant->sender_api_url ?: 'https://sender.q4iltd.com/api/v1/sms/send') }}"></div>
          <div class="v-field"><label class="v-label">Sender ID</label><input class="v-input" name="sender_id" value="{{ old('sender_id', $activeTenant->sender_id ?: 'Q4I') }}" placeholder="Q4I"></div>
        </div>
        <div class="v-field">
          <label class="v-label">Q4I Sender API Key (encrypted)</label>
          <input class="v-input" type="password" name="sender_api_key" placeholder="{{ $activeTenant->sender_api_key ? '•••••••• Saved (encrypted)' : 'Paste Bearer token from sender.q4iltd.com' }}">
        </div>

        <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px">
          <span class="mono" style="color:var(--v-cyan)">Founder Daily Progress Alerts</span>
        </div>
        <div class="v-grid-equal" style="gap:12px">
          <div class="v-field"><label class="v-label">Alert WhatsApp / SMS Phone</label><input class="v-input" name="founder_alert_phone" value="{{ old('founder_alert_phone', $activeTenant->founder_alert_phone) }}" placeholder="+23480..."></div>
          <div class="v-field"><label class="v-label">Alert Email</label><input class="v-input" type="email" name="founder_alert_email" value="{{ old('founder_alert_email', $activeTenant->founder_alert_email) }}" placeholder="founder@q4iltd.com"></div>
        </div>

        <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px">
          <span class="mono" style="color:var(--v-mute)">CRM Resale Metadata (crm.q4iltd.com Ready)</span>
        </div>
        <div class="v-grid-equal" style="gap:12px">
          <div class="v-field"><label class="v-label">External CRM Tenant ID</label><input class="v-input" name="external_crm_id" value="{{ old('external_crm_id', $activeTenant->external_crm_id) }}"></div>
          <div class="v-field"><label class="v-label">Monthly AaaS Fee (₦)</label><input class="v-input" type="number" step="0.01" name="monthly_price_ngn" value="{{ old('monthly_price_ngn', $activeTenant->monthly_price_ngn) }}"></div>
        </div>

        <button class="v-btn" type="submit" data-mag>Save Workspace Settings</button>
      </form>
    </div>

    <div>
      <div class="v-card mb-3 rv">
        <div class="v-card-hd"><h3>Create New Workspace</h3><span class="v-badge cyan">Multi-Tenant AaaS</span></div>
        <p class="text-mute mb-3" style="font-size:13px">Add <strong>host.q4iltd.com</strong>, <strong>crm.q4iltd.com</strong>, <strong>pay.q4iltd.com/gateway</strong>, or an external paying client in seconds.</p>
        <form method="POST" action="{{ route('app.tenants.store') }}">
          @csrf
          <div class="v-field"><label class="v-label">Workspace Name *</label><input class="v-input" name="name" placeholder="e.g. Q4I Hosting" required></div>
          <div class="v-field"><label class="v-label">Slug (optional)</label><input class="v-input" name="slug" placeholder="e.g. hosting"></div>
          <div class="v-field"><label class="v-label">Product Website URL *</label><input class="v-input" type="url" name="product_url" placeholder="https://host.q4iltd.com" required></div>
          <div class="v-field"><label class="v-label">Monthly Price (₦)</label><input class="v-input" type="number" name="monthly_price_ngn" value="75000"></div>
          <div class="v-field"><label class="v-label">External CRM ID</label><input class="v-input" name="external_crm_id" placeholder="crm_client_..."></div>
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
php artisan q4i:founder-digest</div>
      </div>
    </div>
  </div>
@endsection
