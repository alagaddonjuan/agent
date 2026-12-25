@extends('layouts.app')
@section('title', 'Overview')
@section('heading')
  Revenue <span class="it">Command</span> Center
@endsection
@section('subheading', $activeTenant->name . ' · Live attribution, Q4I Closer pipeline & human approval queue')

@section('topbar_actions')
  <form method="POST" action="{{ route('app.leads.discover') }}">
    @csrf
    <button class="v-btn ai sm" type="submit" data-mag>✦ Run Signal Discovery <span class="ar">→</span></button>
  </form>
@endsection

@section('content')
  @php
    $avGradients = [
      ['#0878F8', '#22C7F8'],
      ['#6D5EF7', '#0878F8'],
      ['#10B981', '#22C7F8'],
      ['#F59E0B', '#EF4444'],
      ['#0B3A75', '#6D5EF7'],
    ];
    $capPct = min(100, $activeTenant->daily_outbound_cap > 0 ? round(($navPendingApprovals / $activeTenant->daily_outbound_cap) * 100) : 0);
  @endphp

  <!-- Executive 4-Card KPI Strip -->
  <div class="v-kpis">
    <div class="v-kpi rv" style="--kpi-c:var(--v-cyan)">
      <div class="v-kpi-hd">
        <span>Attributed Revenue ({{ $activeTenant->currency }})</span>
        <div class="v-kpi-ic"><svg viewBox="0 0 24 24"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div>
      </div>
      <strong data-c="{{ $totalRevenue }}" data-d="0" data-prefix="₦">₦{{ number_format($totalRevenue, 0) }}</strong>
      <div class="v-kpi-foot">
        <small>Fees captured: <span class="text-cyan">₦{{ number_format($totalFees, 0) }}</span></small>
        <span class="v-badge live" style="font-size:10px;padding:2px 7px">LIVE</span>
      </div>
      <div class="v-kpi-bar"><i style="width:{{ $totalRevenue > 0 ? 78 : 8 }}%"></i></div>
    </div>

    <div class="v-kpi rv" style="--kpi-c:var(--v-ai)">
      <div class="v-kpi-hd">
        <span>Active Closer Threads</span>
        <div class="v-kpi-ic"><svg viewBox="0 0 24 24"><path d="M4 5h16v11H9l-5 4z"/></svg></div>
      </div>
      <strong data-c="{{ $activeClosings }}" data-d="0">{{ $activeClosings }}</strong>
      <div class="v-kpi-foot">
        <small>{{ $navEscalatedCount }} escalated to rep</small>
        @if($navEscalatedCount > 0)
          <span class="v-badge danger" style="font-size:10px;padding:2px 7px">{{ $navEscalatedCount }} VIP</span>
        @else
          <span class="v-badge ai" style="font-size:10px;padding:2px 7px">AI ON</span>
        @endif
      </div>
      <div class="v-kpi-bar"><i style="width:{{ $activeClosings > 0 ? min(100, $activeClosings * 28) : 6 }}%"></i></div>
    </div>

    <div class="v-kpi rv" style="--kpi-c:var(--v-warning)">
      <div class="v-kpi-hd">
        <span>Pending Approvals</span>
        <div class="v-kpi-ic"><svg viewBox="0 0 24 24"><path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/></svg></div>
      </div>
      <strong data-c="{{ $navPendingApprovals }}" data-d="0">{{ $navPendingApprovals }}</strong>
      <div class="v-kpi-foot">
        <small>Cap: {{ $activeTenant->daily_outbound_cap }}/day</small>
        <span class="v-badge sandbox" style="font-size:10px;padding:2px 7px">HITL</span>
      </div>
      <div class="v-kpi-bar"><i style="width:{{ max(6, $capPct) }}%"></i></div>
    </div>

    <div class="v-kpi rv" style="--kpi-c:var(--v-success)">
      <div class="v-kpi-hd">
        <span>Lead → Paid Conversion</span>
        <div class="v-kpi-ic"><svg viewBox="0 0 24 24"><path d="M4 19 10 13l4 4 6-8"/><path d="M16 9h4v4"/></svg></div>
      </div>
      <strong data-c="{{ $conversionRate }}" data-d="1" data-suffix="%">{{ $conversionRate }}%</strong>
      <div class="v-kpi-foot">
        <small>{{ $paidLeads }} paid of {{ $totalLeads }} leads</small>
        <span class="v-badge cyan" style="font-size:10px;padding:2px 7px">FUNNEL</span>
      </div>
      <div class="v-kpi-bar"><i style="width:{{ max(6, min(100, $conversionRate)) }}%"></i></div>
    </div>
  </div>

  <!-- Row 2: Interactive 7-Day Revenue Chart + Needs Your Approval -->
  <div class="v-grid-2 mb-4">
    <div class="v-card v-card-col rv">
      <div class="v-card-hd">
        <div>
          <h3>7-Day Revenue &amp; Closer Activity</h3>
          <span class="mono">Cyan curve = ₦ Revenue · Purple bars = Messages · Hover for exact values</span>
        </div>
        <span class="v-badge cyan"><i class="pulse-dot"></i> Live</span>
      </div>

      <div class="v-chart-box" style="flex:1">
        <canvas id="revChart" style="width:100%;height:245px;display:block;cursor:crosshair"></canvas>
        <div id="revChartTip" class="v-chart-tip"></div>
      </div>

      <div class="v-chart-stats">
        <div class="v-chart-stat">
          <span>Peak Day</span>
          <b class="text-cyan">{{ $peakDayLabel }} · ₦{{ number_format($peakDayAmount, 0) }}</b>
        </div>
        <div class="v-chart-stat">
          <span>7-Day Settled</span>
          <b class="text-success">₦{{ number_format($weekRevenueTotal, 0) }}</b>
        </div>
        <div class="v-chart-stat">
          <span>Avg Order Value</span>
          <b>₦{{ number_format($avgOrderValue, 0) }}</b>
        </div>
      </div>
    </div>

    <div class="v-card v-card-col rv">
      <div class="v-card-hd">
        <div>
          <h3>Needs Your Approval</h3>
          <span class="mono">Human-in-the-loop safety queue</span>
        </div>
        <a class="v-btn ghost xs" href="{{ route('app.leads', ['tab' => 'approvals']) }}">View all ({{ $navPendingApprovals }})</a>
      </div>
      <div style="flex:1">
        @forelse($pendingApprovals as $idx => $item)
          @php
            $pair = $avGradients[$idx % count($avGradients)];
            $initials = strtoupper(mb_substr($item->lead?->name ?? $item->title, 0, 1));
          @endphp
          <div class="v-ap-item">
            <div class="v-ap-head">
              <div class="flex items-center gap-2" style="min-width:0">
                <div class="v-av" style="--av-a:{{ $pair[0] }};--av-b:{{ $pair[1] }}">{{ $initials }}</div>
                <div style="min-width:0">
                  <div class="v-ap-title">{{ Str::limit($item->title, 42) }}</div>
                  <div class="v-ap-sub">{{ $item->lead?->city ?: 'Nigeria' }} · {{ ucfirst($item->channel) }}</div>
                </div>
              </div>
              <span class="v-badge {{ $item->type === 'cross_sell' ? 'ai' : ($item->type === 'recovery_nudge' ? 'cyan' : 'sandbox') }}">
                {{ ucwords(str_replace('_', ' ', $item->type)) }}
              </span>
            </div>
            <p class="text-mute" style="font-size:12.2px;margin-bottom:10px;line-height:1.45">{{ Str::limit($item->draft_content, 118) }}</p>
            <div class="flex gap-2 items-center">
              <form method="POST" action="{{ route('app.approvals.handle', $item) }}">
                @csrf
                <input type="hidden" name="action" value="approve">
                <button class="v-btn success xs" type="submit">✓ Approve &amp; Send</button>
              </form>
              <form method="POST" action="{{ route('app.approvals.handle', $item) }}">
                @csrf
                <input type="hidden" name="action" value="reject">
                <button class="v-btn danger xs" type="submit">Reject</button>
              </form>
            </div>
          </div>
        @empty
          <div style="padding:36px 12px;text-align:center" class="text-mute">
            <div style="font-size:26px;margin-bottom:6px">✓</div>
            <div style="font-size:13.5px;font-weight:600;color:#F8FAFC">Inbox zero</div>
            <p style="font-size:12.5px;margin-top:3px">No pending approvals right now.</p>
          </div>
        @endforelse
      </div>
    </div>
  </div>

  <!-- Row 3: Live Conversion Funnel + Live Agent Activity Timeline -->
  <div class="v-grid-equal mb-4">
    <div class="v-card v-card-col rv">
      <div class="v-card-hd">
        <div>
          <h3>Live Conversion Funnel</h3>
          <span class="mono">Stage-by-stage drop-off tracking</span>
        </div>
        <span class="v-badge cyan">6 Stages</span>
      </div>
      @php $maxFunnel = max(1, (int) ($funnel[0]['count'] ?? 1)); @endphp
      <div style="display:flex;flex-direction:column;gap:13px;flex:1;justify-content:center">
        @foreach($funnel as $step)
          @php $pct = $maxFunnel > 0 ? round(($step['count'] / $maxFunnel) * 100) : 0; @endphp
          <div class="v-funnel-row">
            <div class="flex items-center justify-between" style="font-size:12.5px">
              <span class="flex items-center gap-2">
                <i style="width:7px;height:7px;border-radius:50%;background:{{ $step['color'] }};display:inline-block;box-shadow:0 0 8px {{ $step['color'] }}"></i>
                {{ $step['label'] }}
              </span>
              <span class="tnum" style="font-family:var(--v-mono);font-size:12px"><strong>{{ $step['count'] }}</strong> <span class="text-mute">({{ $pct }}%)</span></span>
            </div>
            <div class="v-funnel-track">
              <i style="width:{{ max($step['count'] > 0 ? 5 : 0, $pct) }}%;background:linear-gradient(90deg, {{ $step['color'] }}, {{ $step['color'] }}cc);box-shadow:0 0 12px {{ $step['color'] }}55"></i>
            </div>
          </div>
        @endforeach
      </div>
    </div>

    <div class="v-card v-card-col rv">
      <div class="v-card-hd">
        <div>
          <h3>Live Agent Activity</h3>
          <span class="mono">Real-time operational timeline</span>
        </div>
        <a class="v-btn ghost xs" href="{{ route('app.activity') }}">Full Log →</a>
      </div>
      <div class="v-timeline" style="flex:1">
        @forelse($recentActivities as $act)
          @php
            $tlColor = match($act->category) {
              'revenue' => '#10B981',
              'escalation' => '#EF4444',
              'closer' => '#6D5EF7',
              'digest' => '#22C7F8',
              'approval' => '#F59E0B',
              default => '#0878F8',
            };
          @endphp
          <div class="v-tl-row">
            <span class="v-tl-dot" style="--tl-c:{{ $tlColor }}"></span>
            <div style="min-width:0">
              <div style="font-size:13px;font-weight:600;color:#F8FAFC">{{ Str::limit($act->title, 54) }}</div>
              @if($act->details)
                <div class="text-mute" style="font-size:12px;margin-top:2px">{{ Str::limit($act->details, 78) }}</div>
              @endif
            </div>
            <span class="mono nowrap" style="font-size:10px;padding-top:2px">{{ $act->created_at->diffForHumans(null, true) }}</span>
          </div>
        @empty
          <p class="text-mute" style="font-size:13px;padding:24px 0">No live activity recorded yet.</p>
        @endforelse
      </div>
      <div class="flex items-center justify-between gap-2 flex-wrap" style="margin-top:14px;padding-top:12px;border-top:1px solid var(--v-line)">
        <span class="mono" style="font-size:10px">Daily Digest: 8:00 PM WAT</span>
        <form method="POST" action="{{ route('app.activity.digest') }}">
          @csrf
          <button class="v-btn ghost xs" type="submit">Send Digest Now →</button>
        </form>
      </div>
    </div>
  </div>

  <!-- Row 4: Recent Leads + Recent Lifecycle Webhooks -->
  <div class="v-grid-equal">
    <div class="v-card rv">
      <div class="v-card-hd">
        <div>
          <h3>Recent Leads</h3>
          <span class="mono">Latest prospects in pipeline</span>
        </div>
        <a class="v-btn ghost xs" href="{{ route('app.leads') }}">Open Pipeline →</a>
      </div>
      <div class="v-table-wrap">
        <table class="v-table">
          <thead><tr><th>Lead / Business</th><th>Grade</th><th>Stage</th><th class="text-right">Revenue</th></tr></thead>
          <tbody>
            @forelse($recentLeads as $lIdx => $lead)
              @php
                $pair = $avGradients[$lIdx % count($avGradients)];
                $init = strtoupper(mb_substr($lead->business_name ?: $lead->name, 0, 1));
              @endphp
              <tr>
                <td>
                  <div class="flex items-center gap-2">
                    <div class="v-av" style="--av-a:{{ $pair[0] }};--av-b:{{ $pair[1] }};width:30px;height:30px;font-size:11.5px;border-radius:9px">{{ $init }}</div>
                    <div>
                      <div style="font-weight:600;color:#F8FAFC">{{ $lead->business_name ?: $lead->name }}</div>
                      <div class="text-mute" style="font-size:11.5px">{{ $lead->name }} · {{ $lead->city ?: 'Nigeria' }}</div>
                    </div>
                  </div>
                </td>
                <td>
                  @if($lead->ai_grade)
                    <span class="v-badge {{ $lead->ai_grade === 'A' ? 'live' : ($lead->ai_grade === 'B' ? 'blue' : 'sandbox') }}">{{ $lead->ai_grade }} · {{ $lead->ai_score }}</span>
                  @else
                    <span class="text-mute">—</span>
                  @endif
                </td>
                <td>
                  <span class="v-badge {{ $lead->stage === 'paid' ? 'live' : ($lead->stage === 'escalated' ? 'danger' : ($lead->stage === 'conversing' ? 'ai' : '')) }}">
                    {{ ucwords(str_replace('_', ' ', $lead->stage)) }}
                  </span>
                </td>
                <td class="text-right tnum nowrap" style="font-family:var(--v-mono);font-size:12.5px;color:{{ $lead->attributed_revenue > 0 ? 'var(--v-success)' : 'var(--v-mute)' }}">
                  ₦{{ number_format($lead->attributed_revenue, 0) }}
                </td>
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
        <div>
          <h3>Recent Lifecycle Webhooks</h3>
          <span class="mono">Signed HMAC-SHA256 deliveries</span>
        </div>
        <a class="v-btn ghost xs" href="{{ route('app.webhooks') }}">Simulator &amp; Kit →</a>
      </div>
      <div class="v-table-wrap">
        <table class="v-table">
          <thead><tr><th>Event</th><th>Action Taken</th><th class="text-right">When</th></tr></thead>
          <tbody>
            @forelse($recentWebhooks as $evt)
              <tr>
                <td><span class="v-badge cyan">{{ $evt->event_type }}</span></td>
                <td style="font-size:12.2px" class="text-mute">{{ Str::limit($evt->action_taken, 52) }}</td>
                <td class="text-right nowrap" style="font-size:11.5px;color:var(--v-dim)">{{ $evt->created_at->diffForHumans(null, true) }} ago</td>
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
