@extends('layouts.app')
@section('title', 'Closer Inbox')
@section('heading')
  AI <span class="it">Closer</span> Inbox (WhatsApp &amp; Email)
@endsection
@section('subheading', $activeTenant->name . ' · Handle WhatsApp & email replies automatically or take over VIP threads')

@section('topbar_actions')
  <form method="POST" action="{{ route('app.inbox.poll-email') }}">
    @csrf
    <button class="v-btn ghost sm" type="submit">↻ Poll Email Replies</button>
  </form>
@endsection

@section('content')
  <div class="v-inbox">
    <!-- Thread list -->
    <div class="v-card rv" style="padding:14px">
      <div class="v-card-hd mb-2">
        <h3>Threads ({{ $conversations->count() }})</h3>
        <span class="v-badge {{ $activeTenant->isWhatsAppLive() ? 'live' : 'sandbox' }}" style="font-size:10px">
          {{ $activeTenant->isWhatsAppLive() ? 'Meta Live' : 'Simulator' }}
        </span>
      </div>
      <div class="v-thread-list">
        @forelse($conversations as $conv)
          <a href="{{ route('app.inbox', ['conversation' => $conv->id]) }}"
             class="v-thread {{ $activeConversation && $activeConversation->id === $conv->id ? 'active' : '' }}">
            <div class="flex items-center justify-between gap-2">
              <b style="font-size:13.5px">{{ $conv->lead?->name ?? 'Prospect' }}</b>
              <span class="v-badge {{ $conv->status === 'escalated' ? 'danger' : ($conv->status === 'human_takeover' ? 'sandbox' : 'live') }}" style="padding:2px 6px;font-size:10px">
                {{ $conv->status === 'ai_active' ? 'AI ON' : ($conv->status === 'escalated' ? 'VIP' : 'HUMAN') }}
              </span>
            </div>
            <div class="text-mute" style="font-size:12px">{{ $conv->lead?->business_name }} · {{ $conv->channel }}</div>
            <div style="font-size:11.5px;color:var(--v-dim);margin-top:4px">
              {{ Str::limit($conv->messages->last()?->body ?? 'No messages yet', 58) }}
            </div>
          </a>
        @empty
          <p class="text-mute" style="font-size:13px">No threads yet. Use the simulator below to start a live chat!</p>
        @endforelse
      </div>
    </div>

    <!-- Active conversation + simulator -->
    <div class="v-card v-chat-wrap rv" style="padding:0;overflow:hidden">
      <div style="padding:14px 18px;border-bottom:1px solid var(--v-line);display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <div>
          <b style="font-size:15px">{{ $activeConversation?->lead?->name ?? 'New Simulated Thread' }}</b>
          <div class="text-mute" style="font-size:12px">{{ $activeConversation?->channel === 'email' ? ($activeConversation?->lead?->email ?? 'Email') : ($activeConversation?->lead?->phone ?? 'WhatsApp Sandbox') }} · {{ $activeConversation?->lead?->business_name }}</div>
        </div>
        @if($activeConversation)
          <form method="POST" action="{{ route('app.inbox.toggle', $activeConversation) }}">
            @csrf
            <button class="v-btn {{ $activeConversation->status === 'ai_active' ? 'ghost' : 'ai' }} sm" type="submit">
              {{ $activeConversation->status === 'ai_active' ? 'Take Over (Pause AI)' : '✦ Resume AI Autopilot' }}
            </button>
          </form>
        @endif
      </div>

      <div class="v-chat-msgs" id="chatMsgs">
        @if($activeConversation)
          @foreach($activeConversation->messages as $msg)
            <div class="v-bub {{ $msg->direction === 'inbound' ? 'in' : ($msg->sender_type === 'ai_agent' ? 'ai' : 'rep') }}">
              <div>{{ $msg->body }}</div>
              <div class="v-bub-meta">
                <span>{{ $msg->sender_type === 'lead' ? 'Prospect' : ($msg->sender_type === 'ai_agent' ? '✦ Q4I Closer' : 'Human Rep') }}</span>
                @if(!empty($msg->ai_metadata['intent']))<span>intent: {{ $msg->ai_metadata['intent'] }}</span>@endif
                @if($msg->delivery_status)<span>{{ $msg->delivery_status }}</span>@endif
                <span>{{ $msg->created_at->format('H:i') }}</span>
              </div>
            </div>
          @endforeach
        @else
          <div class="text-mute" style="margin:auto;text-align:center;font-size:13.5px">Send a simulated prospect message below to test Q4I Closer!</div>
        @endif
      </div>

      <!-- Simulator Bar -->
      <div style="padding:12px 16px;border-top:1px solid var(--v-line);background:rgba(109,94,247,.06)">
        <div class="flex items-center justify-between flex-wrap gap-2 mb-2">
          <span class="mono" style="color:#c4b5fd">✦ Inbound WhatsApp Simulator</span>
          <div class="flex gap-2 flex-wrap">
            <button type="button" class="v-btn ghost xs" onclick="document.getElementById('simMsg').value='How do I stop fake transfer alerts?'">Fake alert objection</button>
            <button type="button" class="v-btn ghost xs" onclick="document.getElementById('simMsg').value='How much is the monthly fee?'">Ask pricing</button>
            <button type="button" class="v-btn ghost xs" onclick="document.getElementById('simMsg').value='Can I speak with a human rep about bulk enterprise setup?'">Trigger escalation</button>
          </div>
        </div>
        <form method="POST" action="{{ route('app.inbox.simulate') }}" class="flex gap-2 flex-wrap">
          @csrf
          @if($activeConversation)
            <input type="hidden" name="conversation_id" value="{{ $activeConversation->id }}">
          @endif
          <input class="v-input" id="simMsg" style="flex:1;min-width:190px" name="message" placeholder="Simulate what a Nigerian buyer/vendor texts on WhatsApp..." required>
          <select class="v-select" name="media_type" style="width:120px">
            <option value="none">Text</option>
            <option value="image">+ Photo/Flyer</option>
            <option value="audio">+ Voice Note</option>
          </select>
          <button class="v-btn ai sm" type="submit">Simulate →</button>
        </form>
      </div>

      <!-- Human Rep Reply -->
      @if($activeConversation)
        <div style="padding:12px 16px;border-top:1px solid var(--v-line);background:#070A10">
          <form method="POST" action="{{ route('app.inbox.reply', $activeConversation) }}" class="flex gap-2">
            @csrf
            <input class="v-input" name="body" placeholder="Reply manually as a human rep (automatically pauses AI autopilot)..." required>
            <button class="v-btn sm" type="submit">Send as Rep</button>
          </form>
        </div>
      @endif
    </div>

    <!-- Lead Dossier -->
    <div class="v-card rv" style="padding:16px">
      <div class="v-card-hd"><h3>Lead Dossier</h3></div>
      @if($activeConversation?->lead)
        @php $l = $activeConversation->lead; @endphp
        <div class="v-field"><span class="mono">Business / Event</span><div style="font-weight:600;margin-top:3px">{{ $l->business_name ?: '—' }}</div></div>
        <div class="v-field"><span class="mono">Stage &amp; Grade</span>
          <div class="flex gap-2 mt-1">
            <span class="v-badge">{{ str_replace('_', ' ', $l->stage) }}</span>
            @if($l->ai_grade)<span class="v-badge live">{{ $l->ai_grade }} · {{ $l->ai_score }}</span>@endif
          </div>
        </div>
        <div class="v-field"><span class="mono">City / Source</span><div style="font-size:13px;margin-top:3px">{{ $l->city ?: 'Nigeria' }} · {{ $l->source }}</div></div>
        <div class="v-field"><span class="mono">Attributed Revenue</span><div style="font-size:20px;font-weight:600;color:var(--v-cyan);font-family:var(--v-mono)">₦{{ number_format($l->attributed_revenue, 0) }}</div></div>
        @if($l->ai_reasoning)
          <div class="v-field"><span class="mono">AI Fit Reasoning</span><p class="text-mute mt-1" style="font-size:12.5px">{{ $l->ai_reasoning }}</p></div>
        @endif
        @if($l->wa_handoff_url)
          <a class="v-btn ghost sm" style="width:100%" href="{{ $l->wa_handoff_url }}" target="_blank" rel="noopener">Open wa.me link ↗</a>
        @endif
      @else
        <p class="text-mute" style="font-size:13px">Select or simulate a thread to inspect the lead dossier.</p>
      @endif
    </div>
  </div>
@endsection
