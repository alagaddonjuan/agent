@extends('layouts.app')
@section('title', 'Webhooks & Widget')
@section('heading')
  Webhooks &amp; <span class="it">Widget</span> Kit
@endsection
@section('subheading', 'Test lifecycle events before wiring ' . $activeTenant->name . ' — or paste the ready-made Laravel listener & widget snippet')

@section('content')
  @php
    $webhookUrl = url("/api/v1/webhooks/{$activeTenant->slug}");
    $widgetUrl = url("/widget/{$activeTenant->slug}.js");
    $secret = $activeTenant->webhook_secret;
    $laravelSnippet = <<<PHP
// Drop this helper into {$activeTenant->name}'s Laravel app when ready:
\$payload = json_encode([
    'event_id' => 'evt_' . \\Illuminate\\Support\\Str::ulid(),
    'event_type' => 'order.paid', // or store.created, event.draft_created, order.abandoned
    'occurred_at' => now()->toIso8601String(),
    'tenant' => '{$activeTenant->slug}',
    'attribution_ref' => session('valtora_ref'),
    'user' => [
        'external_id' => (string) \$user->id,
        'name' => \$user->name,
        'email' => \$user->email,
        'phone' => \$user->phone,
    ],
    'data' => [
        'order_id' => \$order->reference,
        'amount' => \$order->amount,
        'platform_fee' => \$order->fee,
        'currency' => '{$activeTenant->currency}',
    ],
]);

\$sig = hash_hmac('sha256', \$payload, config('services.valtora.webhook_secret'));

\\Illuminate\\Support\\Facades\\Http::withHeaders([
    'X-Q4I-Signature' => \$sig,
    'X-Idempotency-Key' => \$eventId,
    'Content-Type' => 'application/json',
])->withBody(\$payload, 'application/json')->post('{$webhookUrl}');
PHP;
  @endphp

  <div class="v-grid-equal mb-4">
    <div class="v-card rv">
      <div class="v-card-hd"><h3>Signed Webhook Endpoint</h3><span class="v-badge live">HMAC-SHA256</span></div>
      <div class="v-field">
        <label class="v-label">POST URL</label>
        <div class="flex gap-2">
          <input class="v-input" readonly value="{{ $webhookUrl }}" style="font-family:var(--v-mono);font-size:12px">
          <button class="v-btn ghost sm" type="button" onclick="Valtora.copyText('{{ $webhookUrl }}', this)">Copy</button>
        </div>
      </div>
      <div class="v-field">
        <label class="v-label">Tenant Signing Secret</label>
        <div class="flex gap-2">
          <input class="v-input" readonly value="{{ $secret }}" style="font-family:var(--v-mono);font-size:12px">
          <button class="v-btn ghost sm" type="button" onclick="Valtora.copyText('{{ $secret }}', this)">Copy</button>
          <form method="POST" action="{{ route('app.webhooks.rotate') }}">@csrf<button class="v-btn danger sm" type="submit">Rotate</button></form>
        </div>
      </div>

      <div style="border-top:1px solid var(--v-line);padding-top:14px;margin-top:14px">
        <div class="mono mb-2" style="color:var(--v-cyan)">1-Click Event Simulator (No App Wiring Needed)</div>
        <div class="flex gap-2 flex-wrap">
          @foreach([
            'store.created_empty' => 'store.created (empty)',
            'event.draft_created' => 'event.draft_created',
            'order.abandoned' => 'order.abandoned',
            'order.paid' => 'order.paid (₦125k)',
            'payout.completed' => 'payout.completed',
          ] as $val => $label)
            <form method="POST" action="{{ route('app.webhooks.simulate') }}">
              @csrf
              <input type="hidden" name="event_type" value="{{ $val }}">
              <button class="v-btn {{ $val === 'order.paid' ? 'success' : 'ghost' }} xs" type="submit">Fire {{ $label }}</button>
            </form>
          @endforeach
        </div>
      </div>
    </div>

    <div class="v-card rv">
      <div class="v-card-hd"><h3>Embeddable Web Concierge Widget</h3><span class="v-badge ai">Zero Setup</span></div>
      <p class="text-mute mb-2" style="font-size:13px">Paste this single tag before <code>&lt;/body&gt;</code> on <strong>{{ $activeTenant->product_url }}</strong> to launch a Q4I-themed AI Sales Concierge with 1-click WhatsApp handoff.</p>
      <div class="v-code mb-2" id="widgetCode">&lt;script src="{{ $widgetUrl }}" async&gt;&lt;/script&gt;</div>
      <div class="flex gap-2">
        <button class="v-btn sm" type="button" onclick="Valtora.copyText(document.getElementById('widgetCode').textContent, this)">Copy Script Tag</button>
        <a class="v-btn ghost sm" href="{{ $widgetUrl }}" target="_blank">Inspect JS ↗</a>
      </div>
    </div>
  </div>

  <div class="v-card mb-4 rv">
    <div class="v-card-hd">
      <h3>Ready-to-Paste Laravel Integration Kit</h3>
      <button class="v-btn ghost xs" type="button" onclick="Valtora.copyText(document.getElementById('phpKit').textContent, this)">Copy PHP</button>
    </div>
    <div class="v-code" id="phpKit">{{ $laravelSnippet }}</div>
  </div>

  <div class="v-grid-equal">
    <div class="v-card rv">
      <div class="v-card-hd"><h3>Webhook Delivery Log</h3></div>
      <div class="v-table-wrap">
        <table class="v-table">
          <thead><tr><th>Event Type</th><th>Action Taken</th><th>When</th></tr></thead>
          <tbody>
            @forelse($events as $evt)
              <tr>
                <td><span class="v-badge cyan">{{ $evt->event_type }}</span></td>
                <td style="font-size:12.5px" class="text-mute">{{ $evt->action_taken }}</td>
                <td style="font-size:12px;color:var(--v-dim)">{{ $evt->created_at->diffForHumans() }}</td>
              </tr>
            @empty
              <tr><td colspan="3" class="text-mute">No events yet. Fire one with the simulator above!</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <div class="v-card rv">
      <div class="v-card-hd"><h3>Attributed Revenue Ledger</h3></div>
      <div class="v-table-wrap">
        <table class="v-table">
          <thead><tr><th>Order</th><th>Campaign Ref</th><th>Amount</th><th>Fee</th></tr></thead>
          <tbody>
            @forelse($revenues as $rev)
              <tr>
                <td style="font-family:var(--v-mono);font-size:12px">{{ $rev->external_order_id }}</td>
                <td style="font-size:12px" class="text-mute">{{ $rev->campaign_ref ?: 'direct' }}</td>
                <td style="font-family:var(--v-mono);color:var(--v-success)">₦{{ number_format($rev->amount, 0) }}</td>
                <td style="font-family:var(--v-mono);font-size:12px">₦{{ number_format($rev->platform_fee, 0) }}</td>
              </tr>
            @empty
              <tr><td colspan="4" class="text-mute">No revenue attributed yet.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
@endsection
