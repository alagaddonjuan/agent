@extends('layouts.app')
@section('title', 'Leads & Approvals')
@section('heading')
  Signal Hunter &amp; <span class="it">Approvals</span>
@endsection
@section('subheading', $activeTenant->name . ' · Daily cap: ' . $sentToday . ' / ' . $activeTenant->daily_outbound_cap . ' · Discovery Engine: ' . $activeTenant->activeDiscoveryEngineLabel())

@section('topbar_actions')
  <form method="POST" action="{{ route('app.leads.discover') }}">
    @csrf
    <button class="v-btn ai sm" type="submit" data-mag>✦ Hunt Live Leads <span class="ar">→</span></button>
  </form>
@endsection

@section('content')
  <div class="flex items-center justify-between flex-wrap gap-3 mb-3">
    <div class="v-tabs">
      <a href="{{ route('app.leads', ['tab' => 'leads']) }}" class="{{ !in_array($tab, ['approvals', 'followups', 'experiments'], true) ? 'active' : '' }}">Leads Pipeline ({{ $leads->count() }})</a>
      <a href="{{ route('app.leads', ['tab' => 'approvals']) }}" class="{{ $tab === 'approvals' ? 'active' : '' }}">Approval Queue ({{ $navPendingApprovals }} pending)</a>
      <a href="{{ route('app.leads', ['tab' => 'followups']) }}" class="{{ $tab === 'followups' ? 'active' : '' }}">Follow-Up Cadence ({{ $pendingFollowupsCount ?? 0 }})</a>
      <a href="{{ route('app.leads', ['tab' => 'experiments']) }}" class="{{ $tab === 'experiments' ? 'active' : '' }}">A/B Experiments ({{ ($assets ?? collect())->count() }})</a>
    </div>
    <span class="v-badge {{ $activeTenant->activeDiscoveryEngineLabel() === 'Sandbox' ? 'sandbox' : 'live' }}">
      Hunter: {{ $activeTenant->activeDiscoveryEngineLabel() }}
    </span>
  </div>

  @if($tab === 'approvals')
    <div class="v-card rv">
      <div class="v-card-hd flex-wrap gap-2">
        <h3>Human-in-the-Loop Outbound Queue</h3>
        <div class="flex items-center gap-2 flex-wrap">
          <span class="v-badge sandbox">Safe Rate Cap: {{ $sentToday }} / {{ $activeTenant->daily_outbound_cap }} today</span>
          @if($navPendingApprovals > 0)
            <form method="POST" action="{{ route('app.approvals.approve-all') }}" onsubmit="return confirm('Approve & dispatch all {{ $navPendingApprovals }} pending item(s) within your daily cap?')">
              @csrf
              <button class="v-btn success sm" type="submit">✓ Approve All Pending ({{ $navPendingApprovals }})</button>
            </form>
          @endif
        </div>
      </div>
      @forelse($approvals as $item)
        <div class="v-ap-item">
          <div class="v-ap-meta flex-wrap">
            <div class="flex items-center gap-2">
              <b style="font-size:14px">{{ $item->title }}</b>
              <span class="v-badge cyan">{{ $item->channel }}</span>
              @if($item->channel === 'sms')
                @php $smsLen = strlen($item->draft_content); @endphp
                <span class="v-badge {{ $smsLen <= 155 ? 'live' : 'sandbox' }}" style="font-size:10px">{{ $smsLen }} / 155 chars · {{ $smsLen <= 160 ? '1 SMS page' : 'Will compress to 1' }}</span>
              @endif
              <span class="v-badge {{ $item->status === 'approved' ? 'live' : ($item->status === 'rejected' ? 'danger' : ($item->status === 'scheduled' ? 'cyan' : 'sandbox')) }}">
                {{ $item->status === 'scheduled' && $item->scheduled_for ? 'SCHEDULED · ' . $item->scheduled_for->timezone('Africa/Lagos')->format('M j, g:i A') . ' WAT' : strtoupper($item->status) }}
              </span>
            </div>
            <span class="mono">{{ $item->created_at->diffForHumans() }}</span>
          </div>

          @if($item->status === 'pending')
            <form method="POST" action="{{ route('app.approvals.handle', $item) }}">
              @csrf
              @if($item->channel === 'whatsapp' && !$item->lead?->hasOpenWhatsAppWindow())
                <div class="mono mb-2" style="color:var(--v-warning);font-size:10.5px">
                  ⚠ Cold lead (no active 24h WhatsApp chat) — switch to SMS or Email for instant delivery (both carry your wa.me link).
                </div>
              @endif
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
  @elseif($tab === 'experiments')
    @php
      $a = $abStats['store_preview'] ?? ['total'=>0,'viewed'=>0,'view_rate'=>0,'cta_clicks'=>0,'replied'=>0,'reply_rate'=>0,'paid'=>0];
      $b = $abStats['tech_audit'] ?? ['total'=>0,'viewed'=>0,'view_rate'=>0,'cta_clicks'=>0,'replied'=>0,'reply_rate'=>0,'paid'=>0];
    @endphp
    <div class="v-grid-equal mb-3 rv">
      <div class="v-card">
        <div class="v-card-hd">
          <div>
            <h3>Track A — Instant Store / Ticket Preview</h3>
            <span class="mono">Hosted at /p/{token} · Used when products or social shops are found</span>
          </div>
          @if(($abWinner ?? null) === 'store_preview')
            <span class="v-badge live">WINNER</span>
          @else
            <span class="v-badge cyan">TRACK A</span>
          @endif
        </div>
        <div class="v-grid-equal" style="gap:10px">
          <div><div class="mono">Assets Built</div><div style="font-size:26px;font-weight:700">{{ $a['total'] }}</div></div>
          <div><div class="mono">Opened / View %</div><div style="font-size:26px;font-weight:700">{{ $a['viewed'] }} <span style="font-size:13px;color:var(--v-cyan)">({{ $a['view_rate'] }}%)</span></div></div>
          <div><div class="mono">CTA Clicks</div><div style="font-size:26px;font-weight:700">{{ $a['cta_clicks'] }}</div></div>
          <div><div class="mono">Replies / Paid</div><div style="font-size:26px;font-weight:700">{{ $a['replied'] }} <span style="font-size:13px;color:var(--v-success)">· {{ $a['paid'] }} paid</span></div></div>
        </div>
      </div>

      <div class="v-card">
        <div class="v-card-hd">
          <div>
            <h3>Track B — Conversion &amp; Tech Audit</h3>
            <span class="mono">Hosted at /a/{token} · Used when sites lack products or have gaps</span>
          </div>
          @if(($abWinner ?? null) === 'tech_audit')
            <span class="v-badge live">WINNER</span>
          @else
            <span class="v-badge sandbox">TRACK B</span>
          @endif
        </div>
        <div class="v-grid-equal" style="gap:10px">
          <div><div class="mono">Assets Built</div><div style="font-size:26px;font-weight:700">{{ $b['total'] }}</div></div>
          <div><div class="mono">Opened / View %</div><div style="font-size:26px;font-weight:700">{{ $b['viewed'] }} <span style="font-size:13px;color:var(--v-cyan)">({{ $b['view_rate'] }}%)</span></div></div>
          <div><div class="mono">CTA Clicks</div><div style="font-size:26px;font-weight:700">{{ $b['cta_clicks'] }}</div></div>
          <div><div class="mono">Replies / Paid</div><div style="font-size:26px;font-weight:700">{{ $b['replied'] }} <span style="font-size:13px;color:var(--v-success)">· {{ $b['paid'] }} paid</span></div></div>
        </div>
      </div>
    </div>

    <div class="v-card rv">
      <div class="v-card-hd">
        <h3>Generated Prospect Preview &amp; Audit Pages</h3>
        <span class="v-badge blue">Strategy: {{ strtoupper($activeTenant->effectiveOutreachStrategy()) }}</span>
      </div>
      <div class="v-table-wrap">
        <table class="v-table">
          <thead><tr><th>Lead</th><th>Track</th><th>Platform / Score</th><th>Views</th><th>CTA Clicks</th><th>Link</th></tr></thead>
          <tbody>
            @forelse(($assets ?? []) as $asset)
              <tr>
                <td>
                  <div style="font-weight:600">{{ $asset->lead?->business_name ?: ($asset->lead?->name ?: 'Lead') }}</div>
                  <div class="text-mute" style="font-size:11.5px">{{ Str::limit($asset->findings['summary'] ?? '', 80) }}</div>
                </td>
                <td><span class="v-badge {{ $asset->isAudit() ? 'sandbox' : 'cyan' }}">{{ $asset->isAudit() ? 'Track B · Audit' : 'Track A · Preview' }}</span></td>
                <td style="font-size:12.5px">
                  {{ $asset->source_platform ?: 'Web' }}
                  @if(!empty($asset->findings['social_handle']))
                    <span class="text-cyan">{{ $asset->findings['social_handle'] }}</span>
                  @endif
                  @if($asset->audit_score)<span class="mono">· {{ $asset->audit_score }}/100</span>@endif
                </td>
                <td style="font-family:var(--v-mono)">
                  {{ $asset->views_count }}
                  @if(!empty($asset->findings['last_visitor']))
                    @php $lv = $asset->findings['last_visitor']; @endphp
                    <div class="text-mute" style="font-size:10px;font-family:var(--v-sans);margin-top:2px">
                      {{ $lv['device'] ?? 'Web' }} · {{ $lv['browser'] ?? 'Browser' }} · {{ $lv['ip'] ?? '' }}
                    </div>
                  @endif
                </td>
                <td style="font-family:var(--v-mono);color:var(--v-success)">{{ $asset->cta_clicks_count }}</td>
                <td><a class="v-btn ghost xs" href="{{ $asset->publicUrl() }}?preview=1" target="_blank" rel="noopener">Open ↗</a></td>
              </tr>
            @empty
              <tr><td colspan="6" class="text-mute">No preview or audit pages generated yet. Run a Live Lead Hunt or click "+ Preview/Audit" on any lead!</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  @elseif($tab === 'followups')
    <div class="v-card rv">
      <div class="v-card-hd flex-wrap gap-2">
        <div>
          <h3>+2h / +24h / +72h Automated Follow-Up Cadence</h3>
          <span class="mono">Stops automatically on reply, payment, human takeover, or "STOP" opt-out</span>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
          <span class="v-badge {{ $activeTenant->followup_mode === 'auto_dispatch' ? 'live' : 'cyan' }}">
            Mode: {{ $activeTenant->followup_mode === 'auto_dispatch' ? 'Auto-Dispatch' : 'Approval Queue' }}
          </span>
          <form method="POST" action="{{ route('app.followups.run') }}">
            @csrf
            <button class="v-btn ai sm" type="submit">Run Due Follow-Ups Now</button>
          </form>
        </div>
      </div>

      <div class="v-table-wrap">
        <table class="v-table">
          <thead>
            <tr><th>Lead</th><th>Step</th><th>Channel</th><th>Scheduled (WAT)</th><th>Status</th><th>Action</th></tr>
          </thead>
          <tbody>
            @forelse(($sequences ?? []) as $seq)
              <tr>
                <td>
                  <div style="font-weight:600">{{ $seq->lead?->business_name ?: ($seq->lead?->name ?: 'Deleted Lead') }}</div>
                  <div class="text-mute" style="font-size:12px">{{ $seq->lead?->phone ?: $seq->lead?->email }}</div>
                  @if($seq->message_body)
                    <div style="font-size:11.5px;color:var(--v-dim);margin-top:4px;max-width:340px">{{ Str::limit($seq->message_body, 90) }}</div>
                  @endif
                </td>
                <td><span class="v-badge blue">Step {{ $seq->step_number }} (+{{ $seq->delayHours() }}h)</span></td>
                <td><span class="v-badge cyan">{{ $seq->channel }}</span></td>
                <td style="font-family:var(--v-mono);font-size:12px">{{ $seq->scheduled_at->timezone('Africa/Lagos')->format('M j, g:i A') }}</td>
                <td>
                  <span class="v-badge {{ $seq->status === 'sent' ? 'live' : ($seq->status === 'cancelled' ? 'danger' : ($seq->status === 'queued' ? 'cyan' : 'sandbox')) }}">
                    {{ strtoupper($seq->status) }}
                  </span>
                  @if($seq->cancel_reason)
                    <div class="mono" style="font-size:10px;margin-top:3px">{{ $seq->cancel_reason }}</div>
                  @endif
                </td>
                <td>
                  @if(in_array($seq->status, ['pending', 'queued'], true))
                    <form method="POST" action="{{ route('app.followups.cancel', $seq) }}">
                      @csrf
                      <button class="v-btn danger xs" type="submit">Cancel</button>
                    </form>
                  @else
                    <span class="text-mute" style="font-size:11.5px">—</span>
                  @endif
                </td>
              </tr>
            @empty
              <tr><td colspan="6" class="text-mute">No follow-up steps yet. Approve an outbound pitch or click "Enroll" on any lead in the pipeline.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  @else
    <div class="v-card mb-3 rv">
      <div class="v-card-hd flex-wrap gap-2">
        <div>
          <h3>Live Regional Lead Hunter</h3>
          <span class="mono">Active engine: <strong>{{ $activeTenant->activeDiscoveryEngineLabel() }}</strong> — target any city, region or country (up to 20 leads/hunt)</span>
        </div>
        <a class="v-btn ghost xs" href="{{ route('app.settings', ['scope' => 'global']) }}">Configure Places Key</a>
      </div>
      @php
        $presetRegions = array_values(array_unique(array_merge(
          $activeTenant->effectiveDiscoveryCities(),
          ['Lagos, Nigeria', 'Lekki Lagos, Nigeria', 'Abuja, Nigeria', 'Port Harcourt, Nigeria', 'Ibadan, Nigeria', 'Enugu, Nigeria', 'Kano, Nigeria', 'Accra, Ghana', 'Kumasi, Ghana', 'Abidjan, Ivory Coast', 'Nairobi, Kenya', 'London, UK', 'Maryland, USA']
        )));
        $defaultBatch = $activeTenant->effectiveDiscoveryBatchSize();
      @endphp
      <form method="POST" action="{{ route('app.leads.discover') }}" class="flex gap-2 flex-wrap items-end">
        @csrf
        <div class="v-field" style="flex:2;min-width:190px;margin-bottom:0">
          <label class="v-label">Target Niche / Keyword</label>
          <input class="v-input" name="niche" value="{{ $activeTenant->effectiveDiscoveryQueries()[0] ?? 'wig vendor' }}" placeholder="e.g. wig vendor, event planner">
        </div>
        <div class="v-field" style="flex:1;min-width:180px;margin-bottom:0">
          <label class="v-label">City / Region / Country</label>
          <input class="v-input" name="region" list="q4iRegions" value="{{ $activeTenant->effectiveDiscoveryCities()[0] ?? 'Lagos, Nigeria' }}" placeholder="e.g. Accra, Ghana">
          <datalist id="q4iRegions">
            @foreach($presetRegions as $regionOpt)
              <option value="{{ $regionOpt }}"></option>
            @endforeach
          </datalist>
        </div>
        <div class="v-field" style="width:170px;margin-bottom:0">
          <label class="v-label">Source</label>
          <select class="v-select" name="source_mode">
            <option value="auto">Auto (Maps + Web)</option>
            <option value="social">Instagram &amp; TikTok</option>
          </select>
        </div>
        <div class="v-field" style="width:92px;margin-bottom:0">
          <label class="v-label">Batch</label>
          <select class="v-select" name="limit">
            @foreach([5, 10, 15, 20] as $sz)
              <option value="{{ $sz }}" {{ ($defaultBatch >= $sz && ($sz === 20 || $defaultBatch < $sz + 5)) ? 'selected' : '' }}>{{ $sz }}</option>
            @endforeach
          </select>
        </div>
        <button class="v-btn ai" type="submit" data-mag>✦ Hunt Live Leads</button>
      </form>
    </div>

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
                  <div class="flex items-center gap-2 flex-wrap">
                    <span style="font-weight:600">{{ $lead->business_name ?: $lead->name }}</span>
                    @if($lead->opted_out)
                      <span class="v-badge danger" style="font-size:9.5px;padding:2px 6px">OPTED OUT</span>
                    @endif
                  </div>
                  <div class="text-mute" style="font-size:12px">
                    {{ $lead->name }}
                    @if($lead->social_handle)· <span class="text-cyan">{{ $lead->social_handle }}</span>@endif
                    @if($lead->phone)· {{ $lead->phone }}@endif
                    @if($lead->website_url)· <a href="{{ $lead->website_url }}" target="_blank" rel="noopener" style="color:var(--v-cyan)">Site ↗</a>@endif
                  </div>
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
                    @if($lead->latestAsset)
                      <a class="v-btn {{ $lead->latestAsset->isAudit() ? 'ghost' : 'success' }} xs" href="{{ $lead->latestAsset->publicUrl() }}?preview=1" target="_blank" rel="noopener">
                        {{ $lead->latestAsset->isAudit() ? 'Audit (' . $lead->latestAsset->audit_score . ') ↗' : 'Preview ↗' }}
                      </a>
                      <form method="POST" action="{{ route('app.leads.generate-asset', $lead) }}">
                        @csrf
                        <input type="hidden" name="variant" value="{{ $lead->latestAsset->variant }}">
                        <input type="hidden" name="rebuild" value="1">
                        <button class="v-btn ghost xs" type="submit" title="Re-scrape photos &amp; rebuild preview">↻</button>
                      </form>
                    @else
                      <form method="POST" action="{{ route('app.leads.generate-asset', $lead) }}">
                        @csrf
                        <button class="v-btn ghost xs" type="submit">+ Preview/Audit</button>
                      </form>
                    @endif
                    <form method="POST" action="{{ route('app.leads.score', $lead) }}">
                      @csrf
                      <button class="v-btn ai xs" type="submit">✦ Score</button>
                    </form>
                    @if(!$lead->opted_out && ($lead->phone || $lead->email))
                      <form method="POST" action="{{ route('app.leads.enroll-followup', $lead) }}">
                        @csrf
                        <button class="v-btn ghost xs" type="submit">+2h/24h/72h</button>
                      </form>
                    @endif
                    <form method="POST" action="{{ route('app.leads.toggle-optout', $lead) }}">
                      @csrf
                      <button class="v-btn {{ $lead->opted_out ? 'success' : 'danger' }} xs" type="submit">{{ $lead->opted_out ? 'Restore' : 'Opt-Out' }}</button>
                    </form>
                    @if($lead->wa_handoff_url)
                      <button class="v-btn ghost xs" type="button" onclick="Valtora.copyText('{{ e($lead->wa_handoff_url) }}', this)">wa.me</button>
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
