@extends('layouts.app')
@section('title', 'Leads & Approvals')
@section('heading')
  Signal Hunter &amp; <span class="it">Approvals</span>
@endsection
@section('subheading', $activeTenant->name . ' · Daily cap usage: ' . $sentToday . ' / ' . $activeTenant->daily_outbound_cap . ' approved today')

@section('topbar_actions')
  <form method="POST" action="{{ route('app.leads.discover') }}">
    @csrf
    <button class="v-btn ai sm" type="submit" data-mag>✦ Discover 2 Fresh Leads <span class="ar">→</span></button>
  </form>
@endsection

@section('content')
  <div class="flex items-center justify-between flex-wrap gap-3 mb-3">
    <div class="v-tabs">
      <a href="{{ route('app.leads', ['tab' => 'leads']) }}" class="{{ $tab !== 'approvals' ? 'active' : '' }}">Leads Pipeline ({{ $leads->count() }})</a>
      <a href="{{ route('app.leads', ['tab' => 'approvals']) }}" class="{{ $tab === 'approvals' ? 'active' : '' }}">Approval Queue ({{ $navPendingApprovals }} pending)</a>
    </div>
  </div>

  @if($tab === 'approvals')
    <div class="v-card rv">
      <div class="v-card-hd">
        <h3>Human-in-the-Loop Outbound Queue</h3>
        <span class="v-badge sandbox">Safe Rate Cap: {{ $sentToday }} / {{ $activeTenant->daily_outbound_cap }} today</span>
      </div>
      @forelse($approvals as $item)
        <div class="v-ap-item">
          <div class="v-ap-meta flex-wrap">
            <div class="flex items-center gap-2">
              <b style="font-size:14px">{{ $item->title }}</b>
              <span class="v-badge cyan">{{ $item->channel }}</span>
              <span class="v-badge {{ $item->status === 'approved' ? 'live' : ($item->status === 'rejected' ? 'danger' : ($item->status === 'scheduled' ? 'cyan' : 'sandbox')) }}">
                {{ $item->status === 'scheduled' && $item->scheduled_for ? 'SCHEDULED · ' . $item->scheduled_for->timezone('Africa/Lagos')->format('M j, g:i A') . ' WAT' : strtoupper($item->status) }}
              </span>
            </div>
            <span class="mono">{{ $item->created_at->diffForHumans() }}</span>
          </div>

          @if($item->status === 'pending')
            <form method="POST" action="{{ route('app.approvals.handle', $item) }}">
              @csrf
              <textarea class="v-textarea mb-2" name="draft_content" rows="3">{{ $item->draft_content }}</textarea>
              <div class="flex items-center justify-between flex-wrap gap-2">
                <div class="flex gap-2 items-center flex-wrap">
                  <select class="v-select" name="channel" style="width:170px;padding:6px 10px;font-size:12.5px">
                    <option value="whatsapp" {{ $item->channel === 'whatsapp' ? 'selected' : '' }}>WhatsApp</option>
                    <option value="sms" {{ $item->channel === 'sms' ? 'selected' : '' }}>Africa's Talking SMS</option>
                    <option value="email" {{ $item->channel === 'email' ? 'selected' : '' }}>MailBaby Email</option>
                    <option value="instagram_dm" {{ $item->channel === 'instagram_dm' ? 'selected' : '' }}>IG DM (Manual)</option>
                  </select>
                  <button class="v-btn success sm" type="submit" name="action" value="approve">✓ Approve &amp; Dispatch</button>
                  <button class="v-btn danger sm" type="submit" name="action" value="reject">Reject</button>
                </div>
                @if($item->lead?->wa_handoff_url)
                  <a class="v-btn ghost sm" href="{{ $item->lead->wa_handoff_url }}" target="_blank" rel="noopener">Open wa.me link ↗</a>
                @endif
              </div>
            </form>
          @else
            <p class="text-mute" style="font-size:13px;white-space:pre-wrap">{{ $item->draft_content }}</p>
          @endif
        </div>
      @empty
        <p class="text-mute">No approval items found.</p>
      @endforelse
    </div>
  @else
    <div class="v-grid-equal mb-3">
      <div class="v-card rv">
        <div class="v-card-hd"><h3>Add Prospect Manually</h3></div>
        <form method="POST" action="{{ route('app.leads.store') }}">
          @csrf
          <div class="v-grid-equal" style="gap:10px">
            <div class="v-field"><label class="v-label">Contact Name *</label><input class="v-input" name="name" placeholder="e.g. Chidi Okafor" required></div>
            <div class="v-field"><label class="v-label">Business / Event Name</label><input class="v-input" name="business_name" placeholder="e.g. Kicks by Chidi"></div>
            <div class="v-field"><label class="v-label">WhatsApp Phone</label><input class="v-input" name="phone" placeholder="+23480..."></div>
            <div class="v-field"><label class="v-label">IG / TikTok / X Handle</label><input class="v-input" name="social_handle" placeholder="@kicksbychidi"></div>
            <div class="v-field"><label class="v-label">City</label><input class="v-input" name="city" value="Lagos"></div>
            <div class="v-field"><label class="v-label">Source</label>
              <select class="v-select" name="source">
                <option value="instagram_signal">Instagram Signal</option>
                <option value="tiktok_signal">TikTok Signal</option>
                <option value="x_signal">X / Twitter Signal</option>
                <option value="manual">Manual</option>
              </select>
            </div>
          </div>
          <div class="flex items-center justify-between flex-wrap gap-2">
            <label class="flex items-center gap-2 text-mute" style="font-size:12.5px"><input type="checkbox" name="auto_score" value="1" checked> Auto-score &amp; queue pitch with Q4I Neural Engine</label>
            <button class="v-btn sm" type="submit">+ Add Lead</button>
          </div>
        </form>
      </div>

      <div class="v-card rv">
        <div class="v-card-hd"><h3>Bulk CSV Import &amp; Filters</h3></div>
        <form method="POST" action="{{ route('app.leads.import') }}" enctype="multipart/form-data" class="mb-3">
          @csrf
          <label class="v-label">CSV columns: <code>name, business_name, phone, social_handle, city</code></label>
          <div class="flex gap-2">
            <input class="v-input" type="file" name="csv_file" accept=".csv,.txt" required>
            <button class="v-btn ghost sm" type="submit">Import</button>
          </div>
        </form>
        <form method="GET" action="{{ route('app.leads') }}" class="flex gap-2 flex-wrap">
          <input class="v-input" style="flex:1;min-width:140px" name="q" value="{{ $search }}" placeholder="Search name, @handle, city...">
          <select class="v-select" style="width:130px" name="stage">
            <option value="all">All stages</option>
            @foreach(['discovered','scored','approval_pending','conversing','qualified','onboarded','paid','escalated'] as $st)
              <option value="{{ $st }}" {{ $stage === $st ? 'selected' : '' }}>{{ str_replace('_', ' ', $st) }}</option>
            @endforeach
          </select>
          <select class="v-select" style="width:105px" name="grade">
            <option value="all">All grades</option>
            @foreach(['A','B','C'] as $gr)
              <option value="{{ $gr }}" {{ $grade === $gr ? 'selected' : '' }}>Grade {{ $gr }}</option>
            @endforeach
          </select>
          <button class="v-btn sm" type="submit">Filter</button>
        </form>
      </div>
    </div>

    <div class="v-card rv">
      <div class="v-table-wrap">
        <table class="v-table">
          <thead>
            <tr><th>Lead / Handle</th><th>City &amp; Source</th><th>AI Grade</th><th>Stage</th><th>Revenue</th><th>Actions</th></tr>
          </thead>
          <tbody>
            @forelse($leads as $lead)
              <tr>
                <td>
                  <div style="font-weight:600">{{ $lead->business_name ?: $lead->name }}</div>
                  <div class="text-mute" style="font-size:12px">{{ $lead->name }} @if($lead->social_handle)· <span class="text-cyan">{{ $lead->social_handle }}</span>@endif @if($lead->phone)· {{ $lead->phone }}@endif</div>
                  @if($lead->draft_pitch)
                    <div style="font-size:11.5px;color:var(--v-dim);margin-top:4px;max-width:360px">{{ Str::limit($lead->draft_pitch, 95) }}</div>
                  @endif
                </td>
                <td style="font-size:12.5px">{{ $lead->city ?: 'Nigeria' }}<div class="mono" style="font-size:10px">{{ $lead->source }}</div></td>
                <td>
                  @if($lead->ai_grade)
                    <span class="v-badge {{ $lead->ai_grade === 'A' ? 'live' : ($lead->ai_grade === 'B' ? 'blue' : 'sandbox') }}">
                      {{ $lead->ai_grade }} · {{ $lead->ai_score }}
                    </span>
                  @else
                    <span class="text-mute" style="font-size:12px">Unscored</span>
                  @endif
                </td>
                <td><span class="v-badge {{ $lead->stage === 'paid' ? 'live' : ($lead->stage === 'escalated' ? 'danger' : '') }}">{{ str_replace('_', ' ', $lead->stage) }}</span></td>
                <td style="font-family:var(--v-mono)">₦{{ number_format($lead->attributed_revenue, 0) }}</td>
                <td>
                  <div class="flex gap-2 flex-wrap">
                    <form method="POST" action="{{ route('app.leads.score', $lead) }}">
                      @csrf
                      <button class="v-btn ai xs" type="submit">✦ Score</button>
                    </form>
                    @if($lead->wa_handoff_url)
                      <button class="v-btn ghost xs" type="button" onclick="Valtora.copyText('{{ e($lead->wa_handoff_url) }}', this)">Copy wa.me</button>
                    @endif
                  </div>
                </td>
              </tr>
            @empty
              <tr><td colspan="6" class="text-mute">No leads match this filter.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  @endif
@endsection
