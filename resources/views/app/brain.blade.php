@extends('layouts.app')
@section('title', 'Product Brain')
@section('heading')
  Product <span class="it">Brain</span> &amp; Playbook
@endsection
@section('subheading', 'Single source of truth Q4I Neural Engine uses to score leads, handle objections, and close sales for ' . $activeTenant->name)

@section('content')
  @php $brain = $activeTenant->product_brain ?? []; @endphp

  <div class="v-card mb-3 rv">
    <div class="v-card-hd flex-wrap gap-2">
      <div>
        <h3>✦ Auto-Study Website URL</h3>
        <span class="mono">Paste any product or landing page URL — Q4I reads it and fills Positioning, Pricing, ICP, Objections &amp; Search Keywords automatically</span>
      </div>
      <span class="v-badge cyan">1-Click Setup</span>
    </div>
    <form method="POST" action="{{ route('app.brain.auto-study') }}" class="flex gap-2 flex-wrap">
      @csrf
      <input class="v-input" style="flex:1;min-width:220px" type="url" name="url" value="{{ old('url', $activeTenant->product_url) }}" placeholder="https://host.q4iltd.com" required>
      <button class="v-btn ai sm" type="submit" data-mag>✦ Auto-Study &amp; Fill Brain</button>
    </form>
  </div>

  <form method="POST" action="{{ route('app.brain.update') }}">
    @csrf
    <div class="v-grid-2">
      <div class="v-card rv">
        <div class="v-card-hd"><h3>GTM Positioning &amp; Offer</h3><span class="v-badge ai">Q4I Neural Playbook</span></div>

        <div class="v-field">
          <label class="v-label">Core Positioning</label>
          <textarea class="v-textarea" name="positioning" required>{{ old('positioning', $brain['positioning'] ?? '') }}</textarea>
        </div>

        <div class="v-field">
          <label class="v-label">Pricing, Fees &amp; Payout Summary</label>
          <textarea class="v-textarea" name="pricing" required>{{ old('pricing', $brain['pricing'] ?? '') }}</textarea>
        </div>

        <div class="v-field">
          <label class="v-label">Primary WhatsApp Offer Hook ("Show, Don't Pitch")</label>
          <input class="v-input" name="offer_hook" value="{{ old('offer_hook', $brain['offer_hook'] ?? '') }}" required>
        </div>

        <div class="v-field">
          <label class="v-label">Ideal Customer Profile (ICP)</label>
          <textarea class="v-textarea" name="icp" required>{{ old('icp', $brain['icp'] ?? '') }}</textarea>
        </div>

        <div class="v-field">
          <label class="v-label">Tone &amp; Localization Guidance</label>
          <input class="v-input" name="tone" value="{{ old('tone', $brain['tone'] ?? '') }}" required>
        </div>
      </div>

      <div class="v-card rv">
        <div class="v-card-hd"><h3>Endpoints &amp; Objection Handlers</h3></div>

        <div class="v-field">
          <label class="v-label">Primary Onboarding / Signup URL</label>
          <input class="v-input" type="url" name="onboarding_url" value="{{ old('onboarding_url', $brain['onboarding_url'] ?? $activeTenant->product_url) }}" required>
        </div>

        <div class="v-field">
          <label class="v-label">Optional Action API Base URL (Phase 2 drafts/lookup)</label>
          <input class="v-input" name="action_api_url" value="{{ old('action_api_url', $brain['action_api_url'] ?? '') }}" placeholder="https://.../api/agent">
        </div>

        <div class="v-field">
          <label class="v-label">Settlement &amp; Trust Terms</label>
          <textarea class="v-textarea" name="payout_terms" rows="2">{{ old('payout_terms', $brain['payout_terms'] ?? '') }}</textarea>
        </div>

        <div class="v-field">
          <label class="v-label">Objection Playbook (JSON key/value)</label>
          <textarea class="v-textarea" name="objections_json" rows="9" style="font-family:var(--v-mono);font-size:12px">{{ json_encode($brain['objections'] ?? new stdClass(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</textarea>
        </div>

        <button class="v-btn" style="width:100%" type="submit">Save Product Brain</button>
      </div>
    </div>
  </form>
@endsection
