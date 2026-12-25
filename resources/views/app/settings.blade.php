@extends('layouts.app')
@section('title', 'Workspaces & API')
@section('heading')
  Workspaces &amp; <span class="it">API</span> Keys
@endsection
@section('subheading', 'Configure live credentials per tenant or provision a new AaaS workspace for future crm.q4iltd.com clients')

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
          <span class="mono" style="color:#c4b5fd">✦ Gemini AI Engine (Encrypted Key)</span>
        </div>
        <div class="v-grid-equal" style="gap:12px">
          <div class="v-field"><label class="v-label">Fast Closer Model</label>
            <select class="v-select" name="ai_model_fast">
              @foreach(['gemini-3.6-flash','gemini-3.5-flash-lite','gemini-4-hydrogen'] as $m)
                <option value="{{ $m }}" {{ $activeTenant->ai_model_fast === $m ? 'selected' : '' }}>{{ $m }}</option>
              @endforeach
            </select>
          </div>
          <div class="v-field"><label class="v-label">Reasoning / Scoring Model</label>
            <select class="v-select" name="ai_model_reasoning">
              @foreach(['gemini-3.6-flash','gemini-4-hydrogen','gemini-3.5-flash-lite'] as $m)
                <option value="{{ $m }}" {{ $activeTenant->ai_model_reasoning === $m ? 'selected' : '' }}>{{ $m }}</option>
              @endforeach
            </select>
          </div>
        </div>
        <div class="v-field">
          <label class="v-label">Gemini API Key (leave blank to keep existing / use global <code>GEMINI_API_KEY</code>)</label>
          <input class="v-input" type="password" name="gemini_api_key" placeholder="{{ $activeTenant->gemini_api_key ? '•••••••• Saved (encrypted)' : 'Paste AIza... key for live Gemini replies' }}">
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
          <label class="v-label">Meta Access Token (encrypted — leave blank to keep existing)</label>
          <input class="v-input" type="password" name="whatsapp_access_token" placeholder="{{ $activeTenant->whatsapp_access_token ? '•••••••• Saved (encrypted)' : 'EAAG... permanent system user token' }}">
        </div>

        <div style="border-top:1px solid var(--v-line);padding-top:14px;margin:14px 0 10px">
          <span class="mono" style="color:var(--v-cyan)">CRM Resale Metadata (crm.q4iltd.com Ready)</span>
        </div>
        <div class="v-grid-equal" style="gap:12px">
          <div class="v-field"><label class="v-label">External CRM Tenant ID</label><input class="v-input" name="external_crm_id" value="{{ old('external_crm_id', $activeTenant->external_crm_id) }}"></div>
          <div class="v-field"><label class="v-label">Monthly AaaS Fee (₦)</label><input class="v-input" type="number" step="0.01" name="monthly_price_ngn" value="{{ old('monthly_price_ngn', $activeTenant->monthly_price_ngn) }}"></div>
        </div>

        <button class="v-btn" type="submit">Save Settings</button>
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
          <button class="v-btn ai" style="width:100%" type="submit">+ Provision Workspace</button>
        </form>
      </div>

      <div class="v-card rv">
        <div class="v-card-hd"><h3>CRM Provisioning API</h3></div>
        <p class="text-mute mb-2" style="font-size:12.5px">Header: <code>Authorization: Bearer {{ config('valtora.crm_api_token') }}</code></p>
        <div class="v-code">GET  {{ url('/api/v1/crm/tenants') }}
POST {{ url('/api/v1/crm/tenants') }}
GET  {{ url('/api/v1/crm/tenants/' . $activeTenant->slug . '/summary') }}

Meta WhatsApp Webhook Callback:
{{ url('/api/v1/whatsapp/webhook') }}</div>
      </div>
    </div>
  </div>
@endsection
