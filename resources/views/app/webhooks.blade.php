@extends('layouts.app')
@section('title', 'Webhooks & Widget')
@section('heading')
  Webhooks &amp; <span class="it">Widget</span> Kit
@endsection
@section('subheading', 'Wire ' . $activeTenant->name . ' to Q4I Growth in 10 minutes — signed HMAC webhooks + 1-line Web Concierge widget')

@section('content')
  @php
    $webhookUrl = url("/api/v1/webhooks/{$activeTenant->slug}");
    $widgetUrl = url("/widget/{$activeTenant->slug}.js");
    $secret = $activeTenant->webhook_secret;
    $isEventio = $activeTenant->slug === 'eventio';

    $envSnippet = <<<TXT
# 1) Add to {$activeTenant->name}'s .env:
Q4I_GROWTH_WEBHOOK_URL={$webhookUrl}
Q4I_GROWTH_WEBHOOK_SECRET={$secret}

# 2) Add to config/services.php:
'q4i_growth' => [
    'webhook_url' => env('Q4I_GROWTH_WEBHOOK_URL'),
    'webhook_secret' => env('Q4I_GROWTH_WEBHOOK_SECRET'),
],
TXT;

    $serviceClassSnippet = <<<PHP
<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class Q4iGrowthWebhook
{
    public static function send(string \$eventType, array \$user, array \$data = [], ?string \$attributionRef = null): bool
    {
        \$url = (string) config('services.q4i_growth.webhook_url');
        \$secret = (string) config('services.q4i_growth.webhook_secret');

        if (\$url === '' || \$secret === '') {
            return false;
        }

        \$eventId = 'evt_' . Str::ulid();
        \$payload = json_encode([
            'event_id' => \$eventId,
            'event_type' => \$eventType,
            'occurred_at' => now()->toIso8601String(),
            'tenant' => '{$activeTenant->slug}',
            'attribution_ref' => \$attributionRef ?? session('q4i_ref'),
            'user' => \$user,
            'data' => \$data,
        ], JSON_UNESCAPED_SLASHES);

        \$signature = hash_hmac('sha256', \$payload, \$secret);

        try {
            \$res = Http::timeout(5)
                ->withHeaders([
                    'X-Q4I-Signature' => \$signature,
                    'X-Idempotency-Key' => \$eventId,
                    'Content-Type' => 'application/json',
                ])
                ->withBody(\$payload, 'application/json')
                ->post(\$url);

            return \$res->successful();
        } catch (Throwable \$e) {
            Log::warning('Q4I Growth webhook skipped', ['event' => \$eventType, 'error' => \$e->getMessage()]);
            return false;
        }
    }
}
PHP;

    $triggerSnippet = $isEventio ? <<<PHP
// Eventio Lifecycle Triggers (non-blocking — drop into controllers/listeners):

// 1. Organizer registers:
\App\Services\Q4iGrowthWebhook::send('organizer.registered', [
    'external_id' => (string) \$organizer->id,
    'name' => \$organizer->name,
    'email' => \$organizer->email,
    'phone' => \$organizer->phone,
]);

// 2. Organizer creates draft event (triggers recovery nudge + follow-up cadence):
\App\Services\Q4iGrowthWebhook::send('event.draft_created', [
    'external_id' => (string) \$organizer->id,
    'name' => \$organizer->name,
    'email' => \$organizer->email,
    'phone' => \$organizer->phone,
], ['event_id' => (string) \$event->id, 'title' => \$event->title, 'city' => \$event->city]);

// 3. Buyer abandons ticket checkout:
\App\Services\Q4iGrowthWebhook::send('ticket.order_abandoned', [
    'external_id' => (string) \$buyer->id,
    'name' => \$buyer->name,
    'phone' => \$buyer->phone,
], ['amount' => \$order->total_amount, 'checkout_url' => url("/checkout/{\$order->ref}")]);

// 4. RexPay confirms paid ticket order (attributes ₦ revenue & stops follow-ups):
\App\Services\Q4iGrowthWebhook::send('ticket.order_paid', [
    'external_id' => (string) \$organizer->id,
    'name' => \$organizer->name,
    'email' => \$organizer->email,
    'phone' => \$organizer->phone,
], [
    'order_id' => \$order->reference,
    'amount' => \$order->total_amount,
    'platform_fee' => \$order->platform_fee,
    'currency' => '{$activeTenant->currency}',
]);
PHP : <<<PHP
// Q4I Social Commerce Lifecycle Triggers (non-blocking — drop into controllers/listeners):

// 1. Merchant creates empty store (triggers recovery nudge + +2h/+24h/+72h cadence):
\App\Services\Q4iGrowthWebhook::send('store.created', [
    'external_id' => (string) \$user->id,
    'name' => \$user->name,
    'email' => \$user->email,
    'phone' => \$user->phone,
], ['store_id' => (string) \$store->id, 'business_name' => \$store->name, 'products_count' => \$store->products()->count()]);

// 2. Merchant leaves payout bank pending:
\App\Services\Q4iGrowthWebhook::send('payout_bank.pending', [
    'external_id' => (string) \$user->id,
    'name' => \$user->name,
    'phone' => \$user->phone,
], ['setup_url' => url('/vendor/payout-settings')]);

// 3. Buyer abandons Escrow checkout:
\App\Services\Q4iGrowthWebhook::send('order.abandoned', [
    'external_id' => (string) \$buyer->id,
    'name' => \$buyer->name,
    'phone' => \$buyer->phone,
], ['amount' => \$order->amount, 'checkout_url' => url("/checkout/{\$order->reference}")]);

// 4. Order paid into Escrow Vault (attributes ₦ revenue & cancels follow-ups):
\App\Services\Q4iGrowthWebhook::send('order.paid', [
    'external_id' => (string) \$merchant->id,
    'name' => \$merchant->name,
    'email' => \$merchant->email,
    'phone' => \$merchant->phone,
], [
    'order_id' => \$order->reference,
    'amount' => \$order->amount,
    'platform_fee' => \$order->escrow_fee,
    'currency' => '{$activeTenant->currency}',
    'business_name' => \$store->name,
]);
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
      <p class="text-mute mb-2" style="font-size:13px">Paste this single tag right before <code>&lt;/body&gt;</code> in your main Blade layout on <strong>{{ $activeTenant->product_url }}</strong> to launch the Q4I Closer widget with 1-click WhatsApp handoff.</p>
      <div class="v-code mb-2" id="widgetCode">&lt;script src="{{ $widgetUrl }}" async&gt;&lt;/script&gt;</div>
      <div class="flex gap-2 mb-3">
        <button class="v-btn sm" type="button" onclick="Valtora.copyText(document.getElementById('widgetCode').textContent, this)">Copy Script Tag</button>
        <a class="v-btn ghost sm" href="{{ $widgetUrl }}" target="_blank">Inspect JS ↗</a>
      </div>
      <div style="border-top:1px solid var(--v-line);padding-top:12px">
        <div class="mono mb-1" style="color:var(--v-success)">10-Minute Go-Live Checklist</div>
        <ul class="text-mute" style="font-size:12.5px;margin:0;padding-left:18px;line-height:1.7">
          <li>Paste the widget script tag into <code>resources/views/layouts/app.blade.php</code></li>
          <li>Add the <code>.env</code> keys &amp; <code>Q4iGrowthWebhook.php</code> class below</li>
          <li>Fire 1 test signup / paid order and verify it appears in Live Activity</li>
          <li>Hit <strong>Reset Demo Data &amp; Start Clean</strong> in Workspaces &amp; API</li>
        </ul>
      </div>
    </div>
  </div>

  <div class="v-card mb-4 rv">
    <div class="v-card-hd">
      <h3>Step 1 — .env &amp; config/services.php</h3>
      <button class="v-btn ghost xs" type="button" onclick="Valtora.copyText(document.getElementById('envKit').textContent, this)">Copy Snippet</button>
    </div>
    <div class="v-code" id="envKit">{{ $envSnippet }}</div>
  </div>

  <div class="v-card mb-4 rv">
    <div class="v-card-hd">
      <h3>Step 2 — Drop-in Helper: app/Services/Q4iGrowthWebhook.php</h3>
      <button class="v-btn ghost xs" type="button" onclick="Valtora.copyText(document.getElementById('serviceKit').textContent, this)">Copy Class</button>
    </div>
    <div class="v-code" id="serviceKit">{{ $serviceClassSnippet }}</div>
  </div>

  <div class="v-card mb-4 rv">
    <div class="v-card-hd">
      <h3>Step 3 — {{ $activeTenant->name }} Event Trigger Calls</h3>
      <button class="v-btn ghost xs" type="button" onclick="Valtora.copyText(document.getElementById('triggerKit').textContent, this)">Copy Triggers</button>
    </div>
    <div class="v-code" id="triggerKit">{{ $triggerSnippet }}</div>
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
