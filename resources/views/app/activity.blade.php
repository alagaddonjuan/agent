@extends('layouts.app')
@section('title', 'Live Activity')
@section('heading')
  Live <span class="it">Mission</span> Log
@endsection
@section('subheading', $activeTenant->name . ' · Real-time audit stream of every action, reply, escalation, webhook & revenue event')

@section('topbar_actions')
  <form method="POST" action="{{ route('app.activity.digest') }}">
    @csrf
    <button class="v-btn ai sm" type="submit" data-mag>✦ Send Founder Digest Now <span class="ar">→</span></button>
  </form>
@endsection

@section('content')
  <div class="v-kpis">
    <div class="v-kpi rv" style="--kpi-c:var(--v-cyan)">
      <span>Actions Logged Today</span>
      <strong data-c="{{ $todayStats['actions'] }}" data-d="0">{{ $todayStats['actions'] }}</strong>
      <small>Across all autonomous loops</small>
    </div>
    <div class="v-kpi rv" style="--kpi-c:var(--v-ai)">
      <span>Closer Replies Today</span>
      <strong data-c="{{ $todayStats['replies'] }}" data-d="0">{{ $todayStats['replies'] }}</strong>
      <small>Handled by Q4I Neural Engine</small>
    </div>
    <div class="v-kpi rv" style="--kpi-c:var(--v-warning)">
      <span>Webhooks Received Today</span>
      <strong data-c="{{ $todayStats['webhooks'] }}" data-d="0">{{ $todayStats['webhooks'] }}</strong>
      <small>Signed HMAC lifecycle events</small>
    </div>
    <div class="v-kpi rv" style="--kpi-c:var(--v-success)">
      <span>Revenue Attributed Today</span>
      <strong data-c="{{ $todayStats['revenue'] }}" data-d="0" data-prefix="₦">₦{{ number_format($todayStats['revenue'], 0) }}</strong>
      <small>{{ $activeTenant->currency }} settled orders</small>
    </div>
  </div>

  <div class="flex items-center justify-between flex-wrap gap-3 mb-3 rv">
    <div class="v-tabs" style="flex-wrap:wrap">
      @foreach(['all' => 'All Events', 'closer' => 'Closer', 'escalation' => 'Escalations', 'approval' => 'Approvals', 'webhook' => 'Webhooks', 'revenue' => 'Revenue', 'digest' => 'Digests', 'system' => 'System'] as $key => $label)
        <a href="{{ route('app.activity', ['category' => $key]) }}" class="{{ $category === $key ? 'active' : '' }}">{{ $label }}</a>
      @endforeach
    </div>
    <span class="mono">Founder Alert: {{ $activeTenant->effectiveFounderPhone() ?: ($activeTenant->effectiveFounderEmail() ?: 'Not set — add in Global Settings') }}</span>
  </div>

  <div class="v-card rv">
    <div class="v-card-hd">
      <h3>Chronological Activity Feed</h3>
      <span class="v-badge live"><i class="pulse-dot"></i> Live</span>
    </div>
    <div class="v-table-wrap">
      <table class="v-table">
        <thead><tr><th>Category</th><th>Event &amp; Details</th><th>Channel</th><th>Status</th><th>When</th></tr></thead>
        <tbody>
          @forelse($activities as $act)
            <tr>
              <td>
                <span class="v-badge {{ $act->category === 'revenue' ? 'live' : ($act->category === 'escalation' ? 'danger' : ($act->category === 'closer' ? 'ai' : 'cyan')) }}">
                  {{ $act->category }}
                </span>
              </td>
              <td>
                <div style="font-weight:600;font-size:13.5px">{{ $act->title }}</div>
                @if($act->details)
                  <div class="text-mute" style="font-size:12px;margin-top:2px;white-space:pre-line">{{ Str::limit($act->details, 180) }}</div>
                @endif
              </td>
              <td class="mono" style="font-size:11px">{{ $act->channel ?: '—' }}</td>
              <td><span class="v-badge {{ $act->status === 'warning' ? 'sandbox' : ($act->status === 'failed' ? 'danger' : 'live') }}">{{ $act->status }}</span></td>
              <td style="font-size:12px;color:var(--v-dim);white-space:nowrap">{{ $act->created_at->diffForHumans() }}</td>
            </tr>
          @empty
            <tr><td colspan="5" class="text-mute">No activity recorded for this filter yet.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
@endsection
