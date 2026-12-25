@extends('layouts.app')
@section('title', 'Overview')
@section('heading')
  Revenue <span class="it">Command</span> Center
@endsection
@section('subheading', $activeTenant->name . ' · Live attribution, AI closer pipeline & pending human approvals')

@section('topbar_actions')
  <form method="POST" action="{{ route('app.leads.discover') }}">
    @csrf
    <button class="v-btn ai sm" type="submit" data-mag>✦ Run Signal Discovery <span class="ar">→</span></button>
  </form>
@endsection

@section('content')
  <div class="v-kpis">
    <div class="v-kpi rv" style="--kpi-c:var(--v-cyan)">
      <span>Attributed Revenue ({{ $activeTenant->currency }})</span>
      <strong data-c="{{ $totalRevenue }}" data-d="0" data-prefix="₦">₦{{ number_format($totalRevenue, 0) }}</strong>
      <small>Platform fees captured: ₦{{ number_format($totalFees, 0) }}</small>
    </div>
    <div class="v-kpi rv" style="--kpi-c:var(--v-ai)">
      <span>Active Closer Threads</span>
      <strong data-c="{{ $activeClosings }}" data-d="0">{{ $activeClosings }}</strong>
      <small>{{ $navEscalatedCount }} escalated to human rep</small>
    </div>
    <div class="v-kpi rv" style="--kpi-c:var(--v-warning)">
      <span>Pending HITL Approvals</span>
      <strong data-c="{{ $navPendingApprovals }}" data-d="0">{{ $navPendingApprovals }}</strong>
      <small>Daily cap: {{ $activeTenant->daily_outbound_cap }} sends/day</small>
    </div>
    <div class="v-kpi rv" style="--kpi-c:var(--v-success)">
      <span>Lead → Paid Conversion</span>
      <strong data-c="{{ $conversionRate }}" data-d="1" data-suffix="%">{{ $conversionRate }}%</strong>
      <small>{{ $paidLeads }} paid of {{ $totalLeads }} tracked leads</small>
    </div>
  </div>

  <div class="v-grid-2 mb-4">
    <div class="v-card rv">
      <div class="v-card-hd">
        <div>
          <h3>7-Day Revenue &amp; Closer Activity</h3>
          <span class="mono">Cyan line = ₦ Revenue · Purple bars = Messages</span>
        </div>
        <span class="v-badge cyan"><i class="pulse-dot"></i> Live</span>
      </div>
      <canvas id="revChart" style="width:100%;height:190px;display:block"></canvas>
    </div>

    <div class="v-card rv">
      <div class="v-card-hd">
        <h3>Needs Your Approval</h3>
        <a class="v-btn ghost xs" href="{{ route('app.leads', ['tab' => 'approvals']) }}">View all ({{ $navPendingApprovals }})</a>
      </div>
      @forelse($pendingApprovals as $item)
        <div class="v-ap-item">
          <div class="v-ap-meta">
            <b style="font-size:13px">{{ $item->title }}</b>
            <span class="v-badge {{ $item->type === 'cross_sell' ? 'ai' : ($item->type === 'recovery_nudge' ? 'cyan' : 'sandbox') }}">
              {{ str_replace('_', ' ', $item->type) }}
            </span>
          </div>
          <p class="text-mute" style="font-size:12.5px;margin-bottom:10px">{{ Str::limit($item->draft_content, 130) }}</p>
          <div class="flex gap-2">
            <form method="POST" action="{{ route('app.approvals.handle', $item) }}">
              @csrf
              <input type="hidden" name="action" value="approve">
              <button class="v-btn success xs" type="submit">Approve &amp; Send</button>
            </form>
            <form method="POST" action="{{ route('app.approvals.handle', $item) }}">
              @csrf
              <input type="hidden" name="action" value="reject">
              <button class="v-btn danger xs" type="submit">Reject</button>
            </form>
          </div>
        </div>
      @empty
        <p class="text-mute" style="font-size:13.5px;padding:18px 0">Inbox zero — no pending approvals right now.</p>
      @endforelse
    </div>
  </div>

  <div class="v-grid-equal mb-4">
    <div class="v-card rv">
      <div class="v-card-hd">
        <h3>Live Conversion Funnel</h3>
        <span class="v-badge cyan">6 Stages</span>
      </div>
      @php $maxFunnel = max(1, (int) ($funnel[0]['count'] ?? 1)); @endphp
      <div style="display:flex;flex-direction:column;gap:11px">
        @foreach($funnel as $step)
          @php $pct = $maxFunnel > 0 ? round(($step['count'] / $maxFunnel) * 100) : 0; @endphp
          <div>
            <div class="flex items-center justify-between" style="font-size:12.5px;margin-bottom:4px">
              <span>{{ $step['label'] }}</span>
              <span style="font-family:var(--v-mono)"><strong>{{ $step['count'] }}</strong> <span class="text-mute">({{ $pct }}%)</span></span>
            </div>
            <div style="height:8px;border-radius:99px;background:rgba(255,255,255,.07);overflow:hidden">
              <div style="width:{{ max($step['count'] > 0 ? 6 : 0, $pct) }}%;height:100%;border-radius:99px;background:{{ $step['color'] }};box-shadow:0 0 12px {{ $step['color'] }}55;transition:width .7s ease"></div>
            </div>
          </div>
        @endforeach
      </div>
    </div>

    <div class="v-card rv">
      <div class="v-card-hd">
        <h3>Live Agent Activity</h3>
        <a class="v-btn ghost xs" href="{{ route('app.activity') }}">Full Log →</a>
      </div>
      @forelse($recentActivities as $act)
        <div style="padding:10px 0;border-bottom:1px solid rgba(209,213,219,.07);display:flex;justify-content:space-between;gap:10px;align-items:flex-start">
          <div>
            <div style="font-size:13px;font-weight:600">{{ $act->title }}</div>
            @if($act->details)
              <div class="text-mute" style="font-size:12px">{{ Str::limit($act->details, 85) }}</div>
            @endif
          </div>
          <span class="mono" style="font-size:10px;white-space:nowrap">{{ $act->created_at->diffForHumans(null, true) }}</span>
        </div>
      @empty
        <p class="text-mute" style="font-size:13px">No live activity recorded yet.</p>
      @endforelse
    </div>
  </div>

  <div class="v-grid-equal">
    <div class="v-card rv">
      <div class="v-card-hd">
        <h3>Recent Leads</h3>
        <a class="v-btn ghost xs" href="{{ route('app.leads') }}">Open Pipeline →</a>
      </div>
      <div class="v-table-wrap">
        <table class="v-table">
          <thead><tr><th>Lead / Business</th><th>Grade</th><th>Stage</th><th>Revenue</th></tr></thead>
          <tbody>
            @forelse($recentLeads as $lead)
              <tr>
                <td>
                  <div style="font-weight:600">{{ $lead->business_name ?: $lead->name }}</div>
                  <div class="text-mute" style="font-size:12px">{{ $lead->name }} · {{ $lead->city ?: 'Nigeria' }}</div>
                </td>
                <td>
                  @if($lead->ai_grade)
                    <span class="v-badge {{ $lead->ai_grade === 'A' ? 'live' : ($lead->ai_grade === 'B' ? 'blue' : 'sandbox') }}">{{ $lead->ai_grade }} · {{ $lead->ai_score }}</span>
                  @else
                    <span class="text-mute">—</span>
                  @endif
                </td>
                <td><span class="v-badge">{{ str_replace('_', ' ', $lead->stage) }}</span></td>
                <td style="font-family:var(--v-mono)">₦{{ number_format($lead->attributed_revenue, 0) }}</td>
              </tr>
            @empty
              <tr><td colspan="4" class="text-mute">No leads yet.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <div class="v-card rv">
      <div class="v-card-hd">
        <h3>Recent Lifecycle Webhooks</h3>
        <a class="v-btn ghost xs" href="{{ route('app.webhooks') }}">Simulator &amp; Kit →</a>
      </div>
      <div class="v-table-wrap">
        <table class="v-table">
          <thead><tr><th>Event</th><th>Action Taken</th><th>Time</th></tr></thead>
          <tbody>
            @forelse($recentWebhooks as $evt)
              <tr>
                <td><span class="v-badge cyan">{{ $evt->event_type }}</span></td>
                <td style="font-size:12.5px" class="text-mute">{{ Str::limit($evt->action_taken, 52) }}</td>
                <td style="font-size:12px;color:var(--v-dim)">{{ $evt->created_at->diffForHumans() }}</td>
              </tr>
            @empty
              <tr><td colspan="3" class="text-mute">No webhooks received yet. Try the simulator in Webhooks &amp; Widget.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
<script>
  window.addEventListener('DOMContentLoaded', () => {
    Valtora.drawRevenueChart('revChart', @json($chartLabels), @json($chartRevenue), @json($chartMessages));
  });
  window.addEventListener('resize', () => {
    Valtora.drawRevenueChart('revChart', @json($chartLabels), @json($chartRevenue), @json($chartMessages));
  });
</script>
@endpush
