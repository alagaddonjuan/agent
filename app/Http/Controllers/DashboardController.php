<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesActiveTenant;
use App\Models\ApprovalItem;
use App\Models\Conversation;
use App\Models\FollowupSequence;
use App\Models\Lead;
use App\Models\Message;
use App\Models\PlatformSetting;
use App\Models\ProspectAsset;
use App\Models\Tenant;
use App\Services\CloserOrchestratorService;
use App\Services\FollowupEngineService;
use App\Services\GeminiAgentService;
use App\Services\LeadDiscoveryService;
use App\Services\ProspectAnalyzerService;
use App\Services\Q4iSenderService;
use App\Services\WebhookProcessorService;
use App\Services\WhatsAppCloudService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    use ResolvesActiveTenant;

    public function switchTenant(Request $request)
    {
        $validated = $request->validate([
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
        ]);

        $tenant = Tenant::findOrFail($validated['tenant_id']);
        $request->session()->put('valtora_active_tenant_id', $tenant->id);

        return back()->with('status', "Switched workspace to {$tenant->name}.");
    }

    public function overview(Request $request)
    {
        $shell = $this->sharedShellData($request);
        $tenant = $shell['activeTenant'];

        $totalRevenue = (float) $tenant->revenueAttributions()->sum('amount');
        $totalFees = (float) $tenant->revenueAttributions()->sum('platform_fee');
        $activeClosings = $tenant->conversations()->whereIn('status', ['ai_active', 'escalated'])->count();
        $pendingApprovals = $tenant->approvalItems()->where('status', 'pending')->with('lead')->latest()->take(5)->get();
        $totalLeads = $tenant->leads()->count();
        $paidLeads = $tenant->leads()->where('stage', 'paid')->count();
        $conversionRate = $totalLeads > 0 ? round(($paidLeads / $totalLeads) * 100, 1) : 0;

        // 7-day chart series
        $chartLabels = [];
        $chartRevenue = [];
        $chartMessages = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = Carbon::today()->subDays($i);
            $chartLabels[] = $day->format('D');
            $chartRevenue[] = (float) $tenant->revenueAttributions()
                ->whereDate('occurred_at', $day)
                ->sum('amount');
            $chartMessages[] = (int) $tenant->messages()
                ->whereDate('created_at', $day)
                ->count();
        }

        $recentWebhooks = $tenant->webhookEvents()->latest()->take(5)->get();
        $recentLeads = $tenant->leads()->latest()->take(5)->get();
        $recentActivities = $tenant->activities()->take(5)->get();

        // Chart telemetry footer stats (derived strictly from real tenant data)
        $weekRevenueTotal = array_sum($chartRevenue);
        $peakDayAmount = max($chartRevenue ?: [0]);
        $peakIdx = $peakDayAmount > 0 ? array_search($peakDayAmount, $chartRevenue, true) : false;
        $peakDayLabel = $peakIdx !== false ? $chartLabels[$peakIdx] : '—';
        $orderCount = $tenant->revenueAttributions()->count();
        $avgOrderValue = $orderCount > 0 ? round($totalRevenue / $orderCount) : 0;

        // 6-stage Conversion Funnel
        $funnelDiscovered = $totalLeads;
        $funnelScored = $tenant->leads()->whereNotNull('ai_grade')->count();
        $funnelQueued = $tenant->leads()->whereIn('stage', ['approval_pending', 'conversing', 'qualified', 'onboarded', 'paid', 'escalated'])->count();
        $funnelConversing = $tenant->leads()->whereIn('stage', ['conversing', 'qualified', 'onboarded', 'paid', 'escalated'])->count();
        $funnelQualified = $tenant->leads()->whereIn('stage', ['qualified', 'onboarded', 'paid'])->count();
        $funnelPaid = $paidLeads;

        $funnel = [
            ['label' => 'Discovered', 'count' => $funnelDiscovered, 'color' => '#6D5EF7'],
            ['label' => 'Engine Scored', 'count' => $funnelScored, 'color' => '#0878F8'],
            ['label' => 'Pitched / Queued', 'count' => $funnelQueued, 'color' => '#22C7F8'],
            ['label' => 'WhatsApp Active', 'count' => $funnelConversing, 'color' => '#F59E0B'],
            ['label' => 'Qualified / Live', 'count' => $funnelQualified, 'color' => '#14B8A6'],
            ['label' => 'Paid (₦)', 'count' => $funnelPaid, 'color' => '#10B981'],
        ];

        return view('app.overview', array_merge($shell, compact(
            'totalRevenue',
            'totalFees',
            'activeClosings',
            'pendingApprovals',
            'totalLeads',
            'paidLeads',
            'conversionRate',
            'chartLabels',
            'chartRevenue',
            'chartMessages',
            'weekRevenueTotal',
            'peakDayLabel',
            'peakDayAmount',
            'avgOrderValue',
            'recentWebhooks',
            'recentLeads',
            'recentActivities',
            'funnel'
        )));
    }

    public function leads(Request $request)
    {
        $shell = $this->sharedShellData($request);
        $tenant = $shell['activeTenant'];

        $stage = $request->query('stage');
        $grade = $request->query('grade');
        $search = trim((string) $request->query('q', ''));
        $tab = $request->query('tab', 'leads');

        $query = $tenant->leads()->with('latestAsset')->latest();
        if ($stage && $stage !== 'all') {
            $query->where('stage', $stage);
        }
        if ($grade && $grade !== 'all') {
            $query->where('ai_grade', $grade);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('business_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('social_handle', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%");
            });
        }

        $leads = $query->get();
        $approvals = $tenant->approvalItems()->with('lead')->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest()->get();
        $sentToday = $tenant->approvalItems()->where('status', 'approved')->whereDate('approved_at', today())->count();
        $sequences = $tenant->followupSequences()->with('lead')->latest()->take(60)->get();
        $pendingFollowupsCount = $tenant->followupSequences()->whereIn('status', ['pending', 'queued'])->count();

        // A/B Experiment Scoreboard (Track A: Store Preview vs Track B: Tech Audit)
        $assets = $tenant->prospectAssets()->with('lead')->take(60)->get();
        $buildTrackStats = function (string $variant) use ($tenant) {
            $varAssets = ProspectAsset::where('tenant_id', $tenant->id)->where('variant', $variant)->get();
            $leadIds = $varAssets->pluck('lead_id')->unique();
            $total = $leadIds->count();
            $viewed = $varAssets->where('views_count', '>', 0)->count();
            $clicks = (int) $varAssets->sum('cta_clicks_count');
            $replied = $leadIds->isEmpty() ? 0 : Message::where('tenant_id', $tenant->id)
                ->where('direction', 'inbound')
                ->whereHas('conversation', fn ($q) => $q->whereIn('lead_id', $leadIds))
                ->distinct('conversation_id')
                ->count('conversation_id');
            $paid = $leadIds->isEmpty() ? 0 : Lead::whereIn('id', $leadIds)->where('stage', 'paid')->count();

            return [
                'total' => $total,
                'viewed' => $viewed,
                'view_rate' => $total > 0 ? round(($viewed / $total) * 100, 1) : 0,
                'cta_clicks' => $clicks,
                'replied' => $replied,
                'reply_rate' => $total > 0 ? round(($replied / $total) * 100, 1) : 0,
                'paid' => $paid,
            ];
        };

        $abStats = [
            'store_preview' => $buildTrackStats('store_preview'),
            'tech_audit' => $buildTrackStats('tech_audit'),
        ];
        $abWinner = null;
        if (($abStats['store_preview']['total'] + $abStats['tech_audit']['total']) >= 2) {
            $aScore = ($abStats['store_preview']['reply_rate'] * 2) + $abStats['store_preview']['view_rate'] + ($abStats['store_preview']['cta_clicks'] * 10);
            $bScore = ($abStats['tech_audit']['reply_rate'] * 2) + $abStats['tech_audit']['view_rate'] + ($abStats['tech_audit']['cta_clicks'] * 10);
            if ($aScore > $bScore) {
                $abWinner = 'store_preview';
            } elseif ($bScore > $aScore) {
                $abWinner = 'tech_audit';
            }
        }

        return view('app.leads', array_merge($shell, compact(
            'leads',
            'approvals',
            'sequences',
            'pendingFollowupsCount',
            'assets',
            'abStats',
            'abWinner',
            'stage',
            'grade',
            'search',
            'tab',
            'sentToday'
        )));
    }

    public function storeLead(Request $request, GeminiAgentService $gemini, WhatsAppCloudService $whatsapp)
    {
        $tenant = $this->activeTenant($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'business_name' => ['nullable', 'string', 'max:180'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'social_handle' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:100'],
            'source' => ['nullable', 'string', 'max:40'],
            'auto_score' => ['nullable', 'boolean'],
        ]);

        $lead = Lead::create([
            'tenant_id' => $tenant->id,
            'name' => $data['name'],
            'business_name' => $data['business_name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'social_handle' => $data['social_handle'] ?? null,
            'city' => $data['city'] ?? 'Lagos',
            'source' => $data['source'] ?? 'manual',
            'stage' => 'discovered',
            'attribution_ref' => ($data['source'] ?? 'manual') . '_' . now()->format('Md'),
        ]);

        if ($request->boolean('auto_score', true)) {
            $result = $gemini->scoreAndDraftLead($tenant, $lead);
            $handoffUrl = $whatsapp->buildHandoffUrl($tenant, $result['wa_prefill_text']);
            $lead->update([
                'ai_grade' => $result['grade'],
                'ai_score' => $result['score'],
                'ai_reasoning' => $result['reasoning'],
                'draft_pitch' => $result['draft_pitch'],
                'wa_handoff_url' => $handoffUrl,
                'stage' => 'approval_pending',
            ]);

            ApprovalItem::create([
                'tenant_id' => $tenant->id,
                'lead_id' => $lead->id,
                'type' => 'outbound_pitch',
                'channel' => filled($lead->social_handle) ? 'instagram_dm' : 'whatsapp',
                'title' => "Outbound Pitch: {$lead->business_name}",
                'draft_content' => $result['draft_pitch'] . "\n\nWhatsApp Handoff: {$handoffUrl}",
                'status' => 'pending',
            ]);
        }

        return redirect()->route('app.leads')->with('status', "Added {$lead->name} to {$tenant->name} pipeline.");
    }

    public function importLeadsCsv(Request $request)
    {
        $tenant = $this->activeTenant($request);
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $handle = fopen($request->file('csv_file')->getRealPath(), 'r');
        $header = fgetcsv($handle);
        $count = 0;

        while (($row = fgetcsv($handle)) !== false && $count < 100) {
            if (empty(array_filter($row))) {
                continue;
            }
            $mapped = [];
            if (is_array($header) && count($header) === count($row)) {
                $mapped = array_combine(array_map(fn ($h) => strtolower(trim((string) $h)), $header), $row);
            }
            $name = trim($mapped['name'] ?? $row[0] ?? 'Imported Lead');
            Lead::create([
                'tenant_id' => $tenant->id,
                'name' => $name,
                'business_name' => trim($mapped['business_name'] ?? $mapped['business'] ?? ($row[1] ?? $name)),
                'phone' => trim($mapped['phone'] ?? ($row[2] ?? '')) ?: null,
                'social_handle' => trim($mapped['social_handle'] ?? $mapped['handle'] ?? ($row[3] ?? '')) ?: null,
                'city' => trim($mapped['city'] ?? ($row[4] ?? 'Lagos')),
                'source' => 'csv_import',
                'stage' => 'discovered',
                'attribution_ref' => 'csv_batch_' . now()->format('Ymd'),
            ]);
            $count++;
        }
        fclose($handle);

        return redirect()->route('app.leads')->with('status', "Imported {$count} leads from CSV.");
    }

    public function scoreLead(Request $request, Lead $lead, GeminiAgentService $gemini, WhatsAppCloudService $whatsapp)
    {
        $tenant = $this->activeTenant($request);
        abort_if($lead->tenant_id !== $tenant->id, 404);

        $result = $gemini->scoreAndDraftLead($tenant, $lead);
        $handoffUrl = $whatsapp->buildHandoffUrl($tenant, $result['wa_prefill_text']);

        $lead->update([
            'ai_grade' => $result['grade'],
            'ai_score' => $result['score'],
            'ai_reasoning' => $result['reasoning'],
            'draft_pitch' => $result['draft_pitch'],
            'wa_handoff_url' => $handoffUrl,
            'stage' => in_array($lead->stage, ['paid', 'onboarded', 'conversing'], true) ? $lead->stage : 'approval_pending',
        ]);

        ApprovalItem::create([
            'tenant_id' => $tenant->id,
            'lead_id' => $lead->id,
            'type' => 'outbound_pitch',
            'channel' => filled($lead->social_handle) ? 'instagram_dm' : 'whatsapp',
            'title' => "AI Pitch ({$result['grade']} · {$result['score']}): " . ($lead->business_name ?: $lead->name),
            'draft_content' => $result['draft_pitch'] . "\n\nWhatsApp Handoff: {$handoffUrl}",
            'status' => 'pending',
        ]);

        return back()->with('status', "Scored {$lead->name} as Grade {$result['grade']} ({$result['score']}/100) via Q4I Neural Engine and queued pitch for approval.");
    }

    public function runDiscoveryBatch(Request $request, LeadDiscoveryService $discovery)
    {
        @set_time_limit(120);
        $tenant = $this->activeTenant($request);
        $data = $request->validate([
            'niche' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
            'source_mode' => ['nullable', 'in:auto,social'],
        ]);

        $targetRegion = $data['region'] ?? $data['city'] ?? null;
        $limit = (int) ($data['limit'] ?? $tenant->effectiveDiscoveryBatchSize());
        $sourceMode = (string) ($data['source_mode'] ?? 'auto');

        $res = $discovery->discoverForTenant(
            tenant: $tenant,
            customNiche: $data['niche'] ?? null,
            customCity: $targetRegion,
            limit: $limit,
            sourceMode: $sourceMode
        );

        if (!empty($res['warning'])) {
            return redirect()->route('app.leads')
                ->withErrors(['discovery' => $res['warning']]);
        }

        $dispatchBit = ($res['auto_dispatched'] ?? 0) > 0
            ? ", auto-dispatched {$res['auto_dispatched']}"
            : ', scored & queued pitches for approval';

        return redirect()->route('app.leads', ['tab' => 'approvals'])
            ->with('status', "Lead Hunt ({$res['engine_label']} · {$res['query']}): discovered {$res['created']} fresh lead(s), skipped {$res['skipped_duplicates']} duplicate(s){$dispatchBit}.");
    }

    public function runFollowups(Request $request, FollowupEngineService $engine)
    {
        $tenant = $this->activeTenant($request);
        $stats = $engine->processDueFollowups($tenant);

        return redirect()->route('app.leads', ['tab' => 'followups'])
            ->with('status', "Processed {$stats['processed']} due follow-up(s): {$stats['sent']} sent, {$stats['queued']} queued for approval, {$stats['deferred_wat']} held for WAT window, {$stats['cancelled']} cancelled.");
    }

    public function generateLeadAsset(Request $request, Lead $lead, ProspectAnalyzerService $analyzer)
    {
        $tenant = $this->activeTenant($request);
        abort_if($lead->tenant_id !== $tenant->id, 404);

        $forced = $request->input('variant');
        if (!in_array($forced, ['store_preview', 'tech_audit'], true)) {
            $forced = null;
        }

        $isRebuild = $request->boolean('rebuild');
        $existing = $isRebuild ? $lead->latestAsset : null;

        $asset = $analyzer->buildAssetForLead($tenant, $lead, $forced, null, true, $existing);
        $copy = $analyzer->buildOutreachCopy($tenant, $lead, $asset);
        $products = $asset->findings['products'] ?? [];
        $photoCount = count(array_filter(array_column($products, 'image')));

        if ($existing !== null) {
            $pendingApproval = ApprovalItem::where('tenant_id', $tenant->id)
                ->where('lead_id', $lead->id)
                ->where('status', 'pending')
                ->where('type', 'outbound_pitch')
                ->latest()
                ->first();

            if ($pendingApproval) {
                $pendingApproval->update([
                    'title' => ($asset->isAudit() ? '[Track B · Audit] ' : '[Track A · Preview] ') . ($lead->business_name ?: $lead->name),
                    'draft_content' => filled($lead->phone) ? $copy['sms'] : $copy['email_body'],
                ]);
            }

            $label = $asset->isAudit() ? 'Conversion Audit' : 'Store Preview';

            return back()->with('status', "Rebuilt {$label} ({$asset->publicUrl()}) — scraped {$photoCount} real product photo(s) from {$asset->source_platform}!");
        }

        ApprovalItem::create([
            'tenant_id' => $tenant->id,
            'lead_id' => $lead->id,
            'type' => 'outbound_pitch',
            'channel' => filled($lead->phone) ? 'sms' : (filled($lead->email) ? 'email' : 'instagram_dm'),
            'title' => ($asset->isAudit() ? '[Track B · Audit] ' : '[Track A · Preview] ') . ($lead->business_name ?: $lead->name),
            'draft_content' => filled($lead->phone) ? $copy['sms'] : $copy['email_body'],
            'status' => 'pending',
        ]);

        return back()->with('status', 'Built ' . ($asset->isAudit() ? 'Conversion Audit' : 'Store Preview') . " page ({$asset->publicUrl()}) — scraped {$photoCount} real product photo(s) and queued outreach draft!");
    }

    public function enrollLeadFollowup(Request $request, Lead $lead, FollowupEngineService $engine)
    {
        $tenant = $this->activeTenant($request);
        abort_if($lead->tenant_id !== $tenant->id, 404);

        $created = $engine->enrollLead($tenant, $lead);
        $msg = $created > 0
            ? "Enrolled {$lead->name} in the +2h / +24h / +72h follow-up cadence ({$created} steps)."
            : "Skipped {$lead->name} (already enrolled, opted out, missing contact, or already converted).";

        return back()->with('status', $msg);
    }

    public function toggleLeadOptOut(Request $request, Lead $lead, FollowupEngineService $engine)
    {
        $tenant = $this->activeTenant($request);
        abort_if($lead->tenant_id !== $tenant->id, 404);

        $newState = !$lead->opted_out;
        $lead->update([
            'opted_out' => $newState,
            'autopilot_enabled' => !$newState,
        ]);

        if ($newState) {
            $engine->cancelForLead($lead, 'manual_opt_out');
        }

        return back()->with('status', $newState
            ? "Marked {$lead->name} as Opted Out and cancelled pending follow-ups."
            : "Re-enabled outreach for {$lead->name}.");
    }

    public function cancelFollowup(Request $request, FollowupSequence $sequence)
    {
        $tenant = $this->activeTenant($request);
        abort_if($sequence->tenant_id !== $tenant->id, 404);

        $sequence->update([
            'status' => 'cancelled',
            'cancel_reason' => 'cancelled_by_operator',
        ]);

        return back()->with('status', 'Cancelled scheduled follow-up step.');
    }

    public function handleApproval(Request $request, ApprovalItem $approval, WhatsAppCloudService $whatsapp, Q4iSenderService $sender)
    {
        $tenant = $this->activeTenant($request);
        abort_if($approval->tenant_id !== $tenant->id, 404);

        $data = $request->validate([
            'action' => ['required', 'in:approve,reject'],
            'channel' => ['nullable', 'in:whatsapp,sms,email,instagram_dm'],
            'draft_content' => ['nullable', 'string'],
        ]);

        if (!empty($data['draft_content'])) {
            $approval->draft_content = $data['draft_content'];
        }
        if (!empty($data['channel'])) {
            $approval->channel = $data['channel'];
        }

        if ($data['action'] === 'reject') {
            $approval->update([
                'status' => 'rejected',
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);

            Q4iSenderService::recordActivity(
                tenant: $tenant,
                category: 'approval',
                title: "Rejected: {$approval->title}",
                details: 'Removed from outbound queue by operator.',
                leadId: $approval->lead_id,
                channel: $approval->channel,
                status: 'warning'
            );

            return back()->with('status', "Rejected: {$approval->title}");
        }

        $sentToday = $tenant->approvalItems()->where('status', 'approved')->whereDate('approved_at', today())->count();
        if ($sentToday >= $tenant->daily_outbound_cap) {
            return back()->withErrors([
                'cap' => "Daily outbound cap ({$tenant->daily_outbound_cap}/day) reached for {$tenant->name}. Increase cap in Settings or wait until tomorrow.",
            ]);
        }

        $res = $this->dispatchApprovalItem($tenant, $approval, $whatsapp, $sender);

        return back()->with('status', $res['message']);
    }

    public function approveAllPending(Request $request, WhatsAppCloudService $whatsapp, Q4iSenderService $sender)
    {
        $tenant = $this->activeTenant($request);
        $sentToday = $tenant->approvalItems()->where('status', 'approved')->whereDate('approved_at', today())->count();
        $remaining = max(0, $tenant->daily_outbound_cap - $sentToday);

        if ($remaining === 0) {
            return back()->withErrors([
                'cap' => "Daily outbound cap ({$tenant->daily_outbound_cap}/day) reached for {$tenant->name}. Increase cap in Settings first.",
            ]);
        }

        $pending = $tenant->approvalItems()
            ->with('lead')
            ->where('status', 'pending')
            ->orderBy('created_at')
            ->get();

        $approved = 0;
        $scheduled = 0;
        $skippedCap = 0;

        foreach ($pending as $item) {
            if ($approved >= $remaining) {
                $skippedCap++;
                continue;
            }
            $res = $this->dispatchApprovalItem($tenant, $item, $whatsapp, $sender);
            if ($res['status'] === 'scheduled') {
                $scheduled++;
            } else {
                $approved++;
            }
        }

        $capNote = $skippedCap > 0 ? ", skipped {$skippedCap} (daily cap reached)" : '';

        return back()->with('status', "Approved & dispatched {$approved} item(s), scheduled {$scheduled} for 08:05 WAT{$capNote}.");
    }

    protected function dispatchApprovalItem(
        Tenant $tenant,
        ApprovalItem $approval,
        WhatsAppCloudService $whatsapp,
        Q4iSenderService $sender
    ): array {
        $deliveryNote = 'Queued & logged';
        if ($approval->lead && $approval->channel === 'whatsapp' && $approval->lead->phone) {
            $send = $whatsapp->sendTextMessage($tenant, $approval->lead->phone, $approval->draft_content);
            $deliveryNote = $send['simulated'] ? 'Simulated WhatsApp send (no live WABA token yet)' : ($send['ok'] ? 'Sent via WhatsApp Cloud API' : 'WhatsApp send failed — check logs');

            $conv = Conversation::firstOrCreate(
                ['tenant_id' => $tenant->id, 'lead_id' => $approval->lead->id, 'channel' => 'whatsapp'],
                ['status' => 'ai_active', 'external_thread_id' => $approval->lead->phone, 'last_message_at' => now()]
            );

            Message::create([
                'conversation_id' => $conv->id,
                'tenant_id' => $tenant->id,
                'direction' => 'outbound',
                'sender_type' => 'human_rep',
                'body' => $approval->draft_content,
                'delivery_status' => $send['status'],
                'external_message_id' => $send['external_message_id'],
            ]);
            $conv->update(['last_message_at' => now()]);
            $approval->lead->update(['last_contacted_at' => now(), 'stage' => $approval->lead->stage === 'paid' ? 'paid' : 'conversing']);
        } elseif ($approval->lead && $approval->channel === 'sms' && $approval->lead->phone) {
            $smsType = in_array($approval->type, ['outbound_pitch', 'cross_sell'], true) ? 'promotional' : 'transactional';
            $assetUrl = $approval->lead->latestAsset?->publicUrl() ?: $sender->shortWaUrl($tenant);
            $smsBody = $sender->formatSinglePageSms($approval->draft_content, $assetUrl, 155);
            $approval->draft_content = $smsBody;
            $send = $sender->sendSms($tenant, $approval->lead->phone, $smsBody, $smsType, null, $assetUrl, true);

            if (($send['status'] ?? '') === 'scheduled') {
                $approval->update([
                    'status' => 'scheduled',
                    'scheduled_for' => $send['scheduled_for'],
                    'approved_by' => auth()->id(),
                ]);

                Q4iSenderService::recordActivity(
                    tenant: $tenant,
                    category: 'approval',
                    title: "Scheduled Promo SMS: {$approval->title}",
                    details: $send['note'] ?? 'Queued for 08:05 WAT.',
                    leadId: $approval->lead_id,
                    channel: 'sms',
                    status: 'pending'
                );

                return [
                    'status' => 'scheduled',
                    'message' => $send['note'] ?? 'Scheduled promotional SMS for 08:05 WAT.',
                ];
            }

            $deliveryNote = $send['simulated']
                ? "Simulated Africa's Talking {$smsType} SMS (add API key in Settings)"
                : ($send['ok'] ? "Sent via Africa's Talking ({$smsType} Sender ID)" : 'SMS send failed — check logs');
            $approval->lead->update(['last_contacted_at' => now(), 'stage' => $approval->lead->stage === 'paid' ? 'paid' : 'conversing']);
        } elseif ($approval->lead && $approval->channel === 'email' && $approval->lead->email) {
            $emailBody = strlen(trim($approval->draft_content)) < 180 && $approval->type === 'outbound_pitch'
                ? app(GeminiAgentService::class)->generateEmailOutreachBody($tenant, $approval->lead)
                : $approval->draft_content;
            $asset = $approval->lead->latestAsset;
            $send = $sender->sendEmail(
                toEmail: $approval->lead->email,
                subject: $approval->title,
                body: $emailBody,
                tenant: $tenant,
                ctaUrl: $asset?->publicUrl(),
                ctaLabel: $asset ? ($asset->isAudit() ? 'View Your Free Conversion Audit' : 'Preview Your Live Storefront') : null,
                waUrl: $approval->lead->wa_handoff_url,
                eyebrow: $asset ? ($asset->isAudit() ? 'Free Conversion Audit' : 'Dedicated Live Preview') : ucwords(str_replace('_', ' ', $approval->type)),
                headline: $approval->title
            );
            $deliveryNote = $send['simulated'] ? 'Logged HTML Email (configure MailBaby SMTP in .env)' : ($send['ok'] ? 'Sent branded HTML Email via MailBaby' : 'Email send failed — check logs');
            $approval->lead->update(['last_contacted_at' => now(), 'stage' => $approval->lead->stage === 'paid' ? 'paid' : 'conversing']);
        }

        $approval->update([
            'status' => 'approved',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        // Auto-enroll unclosed leads into +2h / +24h / +72h cadence after initial pitch or recovery nudge
        if ($tenant->auto_followup_enabled && $approval->lead && in_array($approval->type, ['outbound_pitch', 'recovery_nudge'], true)) {
            app(FollowupEngineService::class)->enrollLead($tenant, $approval->lead);
        }

        Q4iSenderService::recordActivity(
            tenant: $tenant,
            category: 'approval',
            title: "Approved: {$approval->title}",
            details: $deliveryNote,
            leadId: $approval->lead_id,
            channel: $approval->channel,
            status: 'success'
        );

        return [
            'status' => 'approved',
            'message' => "Approved: {$approval->title} ({$deliveryNote}).",
        ];
    }

    public function inbox(Request $request)
    {
        $shell = $this->sharedShellData($request);
        $tenant = $shell['activeTenant'];

        $conversations = $tenant->conversations()
            ->with(['lead', 'messages'])
            ->orderByDesc('last_message_at')
            ->get();

        $activeId = (int) $request->query('conversation', $conversations->first()?->id ?? 0);
        $activeConversation = $conversations->firstWhere('id', $activeId) ?? $conversations->first();

        return view('app.inbox', array_merge($shell, compact('conversations', 'activeConversation')));
    }

    public function simulateInbound(Request $request, CloserOrchestratorService $orchestrator)
    {
        $tenant = $this->activeTenant($request);
        $data = $request->validate([
            'conversation_id' => ['nullable', 'integer'],
            'prospect_name' => ['nullable', 'string', 'max:150'],
            'prospect_phone' => ['nullable', 'string', 'max:40'],
            'message' => ['required', 'string', 'max:1500'],
            'media_type' => ['nullable', 'in:none,image,audio'],
        ]);

        $conversation = null;
        $lead = null;
        if (!empty($data['conversation_id'])) {
            $conversation = Conversation::where('tenant_id', $tenant->id)->find($data['conversation_id']);
            $lead = $conversation?->lead;
        }

        $media = ($data['media_type'] ?? 'none') !== 'none'
            ? ['type' => $data['media_type'], 'caption' => $data['message']]
            : null;

        $result = $orchestrator->handleInbound(
            tenant: $tenant,
            channel: $conversation?->channel ?? 'whatsapp',
            body: $data['message'],
            phone: $lead?->phone ?? ($data['prospect_phone'] ?: '+234809' . rand(1000000, 9999999)),
            name: $lead?->name ?? ($data['prospect_name'] ?: 'Lagos Test Prospect'),
            existingLead: $lead,
            existingConversation: $conversation,
            media: $media,
            sendViaWhatsApp: false
        );

        $statusMsg = $result['ai_skipped']
            ? 'Inbound message recorded. AI autopilot is paused because human takeover is active.'
            : 'Simulated inbound WhatsApp message & generated AI Closer reply.';

        return redirect()->route('app.inbox', ['conversation' => $result['conversation']->id])
            ->with('status', $statusMsg);
    }

    public function pollEmailReplies(Request $request, \App\Services\EmailReplyPollerService $poller)
    {
        $stats = $poller->poll(20);

        if (!$stats['ok']) {
            return back()->withErrors(['imap' => $stats['error'] ?? 'IMAP check failed.']);
        }

        return back()->with('status', "Checked {$stats['checked']} unread email(s): {$stats['matched']} matched lead(s), {$stats['replied']} AI reply(ies) sent, {$stats['ignored']} ignored.");
    }

    public function sendHumanReply(Request $request, Conversation $conversation, WhatsAppCloudService $whatsapp, Q4iSenderService $sender)
    {
        $tenant = $this->activeTenant($request);
        abort_if($conversation->tenant_id !== $tenant->id, 404);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $status = 'simulated';
        $extId = null;
        if ($conversation->channel === 'whatsapp' && $conversation->lead?->phone) {
            $send = $whatsapp->sendTextMessage($tenant, $conversation->lead->phone, $data['body']);
            $status = $send['status'];
            $extId = $send['external_message_id'];
        } elseif ($conversation->channel === 'email' && filled($conversation->lead?->email)) {
            $send = $sender->sendEmail(
                toEmail: $conversation->lead->email,
                subject: "Re: {$tenant->name}",
                body: $data['body'],
                tenant: $tenant,
                waUrl: $whatsapp->buildHandoffUrl($tenant, "Hi {$tenant->name}! Continuing our email chat."),
                eyebrow: 'Reply from Q4I Team',
                headline: "Re: {$tenant->name}"
            );
            $status = $send['status'] ?? ($send['ok'] ? 'sent' : 'failed');
        }

        Message::create([
            'conversation_id' => $conversation->id,
            'tenant_id' => $tenant->id,
            'direction' => 'outbound',
            'sender_type' => 'human_rep',
            'body' => $data['body'],
            'delivery_status' => $status,
            'external_message_id' => $extId,
        ]);

        $conversation->update([
            'status' => 'human_takeover',
            'last_message_at' => now(),
        ]);
        $conversation->lead?->update(['autopilot_enabled' => false, 'last_contacted_at' => now()]);

        return redirect()->route('app.inbox', ['conversation' => $conversation->id])
            ->with('status', 'Human reply sent. Conversation is now in Human Takeover mode.');
    }

    public function toggleAutopilot(Request $request, Conversation $conversation)
    {
        $tenant = $this->activeTenant($request);
        abort_if($conversation->tenant_id !== $tenant->id, 404);

        $enableAi = $conversation->status !== 'ai_active';
        $conversation->update(['status' => $enableAi ? 'ai_active' : 'human_takeover']);
        $conversation->lead?->update([
            'autopilot_enabled' => $enableAi,
            'escalated_to_human' => !$enableAi ? $conversation->lead->escalated_to_human : false,
        ]);

        return redirect()->route('app.inbox', ['conversation' => $conversation->id])
            ->with('status', $enableAi ? 'AI Autopilot resumed for this conversation.' : 'Conversation switched to Human Takeover.');
    }

    public function autoStudyBrain(Request $request, ProspectAnalyzerService $analyzer)
    {
        $tenant = $this->activeTenant($request);
        $data = $request->validate([
            'url' => ['nullable', 'url', 'max:255'],
        ]);

        $url = trim((string) (($data['url'] ?? null) ?: $tenant->product_url));
        $result = $analyzer->studyWebsiteForBrain($tenant, $url);

        $updates = [
            'product_brain' => array_merge($tenant->product_brain ?? [], $result['product_brain']),
        ];
        if (!empty($result['discovery_queries'])) {
            $updates['discovery_queries'] = $result['discovery_queries'];
        }
        $tenant->update($updates);

        Q4iSenderService::recordActivity(
            tenant: $tenant,
            category: 'system',
            title: "Auto-Studied Website for Product Brain: {$tenant->name}",
            details: $result['fetched']
                ? "Analyzed {$url} and populated positioning, pricing, ICP, objections, and discovery keywords."
                : "Could not fetch live HTML from {$url}; populated starter Product Brain from URL metadata.",
            channel: 'system',
            status: $result['fetched'] ? 'success' : 'warning'
        );

        return redirect()->route('app.brain')->with('status', $result['fetched']
            ? "Auto-studied {$url} and populated {$tenant->name}'s Product Brain & search keywords!"
            : "Saved starter Product Brain for {$url} (live site unreachable — please review fields below).");
    }

    public function brain(Request $request)
    {
        $shell = $this->sharedShellData($request);

        return view('app.brain', $shell);
    }

    public function updateBrain(Request $request)
    {
        $tenant = $this->activeTenant($request);
        $data = $request->validate([
            'positioning' => ['required', 'string', 'max:1000'],
            'pricing' => ['required', 'string', 'max:1000'],
            'offer_hook' => ['required', 'string', 'max:600'],
            'icp' => ['required', 'string', 'max:1000'],
            'tone' => ['required', 'string', 'max:600'],
            'onboarding_url' => ['required', 'url', 'max:255'],
            'action_api_url' => ['nullable', 'string', 'max:255'],
            'payout_terms' => ['nullable', 'string', 'max:600'],
            'objections_json' => ['nullable', 'string'],
        ]);

        $objections = $tenant->product_brain['objections'] ?? [];
        if (!empty($data['objections_json'])) {
            $decoded = json_decode($data['objections_json'], true);
            if (is_array($decoded)) {
                $objections = $decoded;
            }
        }

        $tenant->update([
            'product_brain' => [
                'positioning' => $data['positioning'],
                'pricing' => $data['pricing'],
                'offer_hook' => $data['offer_hook'],
                'icp' => $data['icp'],
                'tone' => $data['tone'],
                'onboarding_url' => $data['onboarding_url'],
                'action_api_url' => $data['action_api_url'] ?? '',
                'payout_terms' => $data['payout_terms'] ?? '',
                'objections' => $objections,
            ],
        ]);

        return back()->with('status', "Updated Product Brain & Closer Playbook for {$tenant->name}.");
    }

    public function webhooks(Request $request)
    {
        $shell = $this->sharedShellData($request);
        $tenant = $shell['activeTenant'];

        $events = $tenant->webhookEvents()->latest()->take(25)->get();
        $revenues = $tenant->revenueAttributions()->with('lead')->latest('occurred_at')->take(10)->get();

        return view('app.webhooks', array_merge($shell, compact('events', 'revenues')));
    }

    public function rotateWebhookSecret(Request $request)
    {
        $tenant = $this->activeTenant($request);
        $tenant->update(['webhook_secret' => 'whsec_' . Str::slug($tenant->slug, '_') . '_' . Str::random(32)]);

        return back()->with('status', 'Webhook HMAC secret rotated. Update your Laravel app .env when ready.');
    }

    public function simulateWebhook(Request $request, WebhookProcessorService $processor)
    {
        $tenant = $this->activeTenant($request);
        $preset = $request->validate([
            'event_type' => ['required', 'string'],
        ])['event_type'];

        $orderId = 'SIM-' . rand(10000, 99999);
        $payload = match ($preset) {
            'store.created_empty' => [
                'event_id' => 'evt_' . Str::random(10),
                'event_type' => 'store.created',
                'occurred_at' => now()->toIso8601String(),
                'tenant' => $tenant->slug,
                'attribution_ref' => 'ig_lagos_sim',
                'user' => ['external_id' => 'sim_u_901', 'name' => 'Adaeze Nwankwo', 'phone' => '+2348095559901', 'email' => 'adaeze@simstore.ng'],
                'data' => ['store_id' => 'str_901', 'business_name' => 'Adaeze Closet', 'products_count' => 0, 'store_url' => 'https://pay.q4iltd.com/shop/adaeze-closet'],
            ],
            'event.draft_created' => [
                'event_id' => 'evt_' . Str::random(10),
                'event_type' => 'event.draft_created',
                'occurred_at' => now()->toIso8601String(),
                'tenant' => $tenant->slug,
                'attribution_ref' => 'ev_ig_sim',
                'user' => ['external_id' => 'sim_o_701', 'name' => 'Tunde Bakare', 'phone' => '+2348025557701', 'email' => 'tunde@islandvibes.ng'],
                'data' => ['event_id' => 'ev_701', 'title' => 'Victoria Island Boat Party', 'city' => 'Lagos', 'missing_steps' => ['ticket_tiers', 'payout_bank']],
            ],
            'order.abandoned' => [
                'event_id' => 'evt_' . Str::random(10),
                'event_type' => 'order.abandoned',
                'occurred_at' => now()->toIso8601String(),
                'tenant' => $tenant->slug,
                'attribution_ref' => 'wa_cart_sim',
                'user' => ['external_id' => 'sim_b_401', 'name' => 'Bola Akintola', 'phone' => '+2348125554401'],
                'data' => ['amount' => 38500, 'checkout_url' => $tenant->product_url],
            ],
            'order.paid' => [
                'event_id' => 'evt_' . Str::random(10),
                'event_type' => $tenant->slug === 'eventio' ? 'ticket.order_paid' : 'order.paid',
                'occurred_at' => now()->toIso8601String(),
                'tenant' => $tenant->slug,
                'attribution_ref' => 'wa_inbound_sim',
                'user' => ['external_id' => 'sim_p_501', 'name' => 'Yusuf Ibrahim', 'phone' => '+2348035555501', 'email' => 'yusuf@kicksng.com'],
                'data' => ['order_id' => $orderId, 'amount' => 125000, 'platform_fee' => $tenant->slug === 'eventio' ? 6250 : 1875, 'currency' => 'NGN', 'business_name' => 'Yusuf Sneaker Lab'],
            ],
            default => [
                'event_id' => 'evt_' . Str::random(10),
                'event_type' => 'payout.completed',
                'occurred_at' => now()->toIso8601String(),
                'tenant' => $tenant->slug,
                'user' => ['external_id' => 'sim_m_601', 'name' => 'Nneka Eze', 'phone' => '+2348055556601'],
                'data' => ['amount' => 84000, 'currency' => 'NGN'],
            ],
        };

        $result = $processor->process($tenant, $payload, 'sim_' . Str::uuid());

        return back()->with('status', "Simulated {$payload['event_type']}: {$result['action_taken']}");
    }

    public function settings(Request $request, Q4iSenderService $sender)
    {
        $shell = $this->sharedShellData($request);
        $globalSettings = PlatformSetting::current();
        $scope = $request->query('scope', 'global');
        $promoWindowOpen = $sender->isPromoWindowOpen();
        $nextPromoWindow = $sender->nextPromoWindowUtc()->timezone('Africa/Lagos')->format('M j, g:i A') . ' WAT';

        return view('app.settings', array_merge($shell, compact('globalSettings', 'scope', 'promoWindowOpen', 'nextPromoWindow')));
    }

    public function updateGlobalSettings(Request $request)
    {
        $global = PlatformSetting::current();
        $data = $request->validate([
            'ai_model_fast' => ['required', 'string', 'max:64'],
            'ai_model_reasoning' => ['required', 'string', 'max:64'],
            'gemini_api_key' => ['nullable', 'string', 'max:255'],
            'at_username' => ['nullable', 'string', 'max:64'],
            'at_api_url' => ['nullable', 'url', 'max:255'],
            'at_api_key' => ['nullable', 'string', 'max:500'],
            'at_sender_transactional' => ['nullable', 'string', 'max:32'],
            'at_sender_promotional' => ['nullable', 'string', 'max:32'],
            'whatsapp_waba_id' => ['nullable', 'string', 'max:64'],
            'whatsapp_phone_number_id' => ['nullable', 'string', 'max:64'],
            'whatsapp_display_number' => ['nullable', 'string', 'max:32'],
            'whatsapp_verify_token' => ['nullable', 'string', 'max:128'],
            'whatsapp_access_token' => ['nullable', 'string', 'max:1000'],
            'google_places_api_key' => ['nullable', 'string', 'max:500'],
            'apify_api_token' => ['nullable', 'string', 'max:500'],
            'imap_host' => ['nullable', 'string', 'max:180'],
            'imap_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'imap_encryption' => ['nullable', 'in:ssl,tls,none'],
            'imap_username' => ['nullable', 'string', 'max:180'],
            'imap_password' => ['nullable', 'string', 'max:500'],
            'email_auto_reply_enabled' => ['nullable', 'boolean'],
            'founder_alert_phone' => ['nullable', 'string', 'max:40'],
            'founder_alert_email' => ['nullable', 'email', 'max:180'],
            'auto_discovery_enabled' => ['nullable', 'boolean'],
            'auto_followup_enabled' => ['nullable', 'boolean'],
        ]);

        $updates = [
            'ai_model_fast' => $data['ai_model_fast'],
            'ai_model_reasoning' => $data['ai_model_reasoning'],
            'at_username' => ($data['at_username'] ?? null) ?: 'q4gl-ml',
            'at_api_url' => ($data['at_api_url'] ?? null) ?: 'https://api.africastalking.com/version1/messaging',
            'at_sender_transactional' => $data['at_sender_transactional'] ?? null,
            'at_sender_promotional' => $data['at_sender_promotional'] ?? null,
            'whatsapp_waba_id' => $data['whatsapp_waba_id'] ?? null,
            'whatsapp_phone_number_id' => $data['whatsapp_phone_number_id'] ?? null,
            'whatsapp_display_number' => $data['whatsapp_display_number'] ?? '+2349045936806',
            'whatsapp_verify_token' => $data['whatsapp_verify_token'] ?? 'q4i_global_verify_2026',
            'imap_host' => $data['imap_host'] ?? $global->imap_host,
            'imap_port' => (int) ($data['imap_port'] ?? ($global->imap_port ?: 993)),
            'imap_encryption' => $data['imap_encryption'] ?? ($global->imap_encryption ?: 'ssl'),
            'imap_username' => $data['imap_username'] ?? $global->imap_username,
            'email_auto_reply_enabled' => $request->boolean('email_auto_reply_enabled'),
            'founder_alert_phone' => $data['founder_alert_phone'] ?? null,
            'founder_alert_email' => $data['founder_alert_email'] ?? null,
            'auto_discovery_enabled' => $request->boolean('auto_discovery_enabled'),
            'auto_followup_enabled' => $request->boolean('auto_followup_enabled'),
        ];

        if (filled($data['gemini_api_key'] ?? null)) {
            $updates['gemini_api_key'] = $data['gemini_api_key'];
        }
        if (filled($data['at_api_key'] ?? null)) {
            $updates['at_api_key'] = $data['at_api_key'];
        }
        if (filled($data['whatsapp_access_token'] ?? null)) {
            $updates['whatsapp_access_token'] = $data['whatsapp_access_token'];
        }
        if (filled($data['google_places_api_key'] ?? null)) {
            $updates['google_places_api_key'] = $data['google_places_api_key'];
        }
        if (filled($data['apify_api_token'] ?? null)) {
            $updates['apify_api_token'] = $data['apify_api_token'];
        }
        if (filled($data['imap_password'] ?? null)) {
            $updates['imap_password'] = $data['imap_password'];
        }

        $global->update($updates);

        Q4iSenderService::recordActivity(
            tenant: $this->activeTenant($request),
            category: 'system',
            title: 'Updated Global Q4I Platform Defaults',
            details: 'Shared engine, Africa\'s Talking, WABA & Founder Alert defaults updated for all workspaces.',
            channel: 'system',
            status: 'success'
        );

        return redirect()->route('app.settings', ['scope' => 'global'])
            ->with('status', 'Saved Global Q4I Defaults — all inheriting workspaces updated immediately!');
    }

    public function testSms(Request $request, Q4iSenderService $sender)
    {
        $tenant = $this->activeTenant($request);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:40'],
            'sms_type' => ['required', 'in:transactional,promotional'],
        ]);

        $msg = "Test from {$tenant->name} via Q4I Growth ({$data['sms_type']} route).";
        $res = $sender->sendSms($tenant, $data['phone'], $msg, $data['sms_type']);

        $summary = ($res['status'] ?? '') === 'scheduled'
            ? ($res['note'] ?? 'Held for 08:05 WAT promo window.')
            : (($res['simulated'] ?? false)
                ? "Simulated {$data['sms_type']} SMS to {$res['to']} (Sender: {$res['sender_id']}). Paste your Africa's Talking API key to send live."
                : ($res['ok'] ? "Live {$data['sms_type']} SMS dispatched to {$res['to']}!" : 'SMS failed: ' . ($res['error'] ?? 'unknown')));

        Q4iSenderService::recordActivity(
            tenant: $tenant,
            category: 'system',
            title: "Test SMS ({$data['sms_type']}) → {$data['phone']}",
            details: $summary,
            channel: 'sms',
            status: $res['ok'] ? (($res['status'] ?? '') === 'scheduled' ? 'pending' : 'success') : 'failed'
        );

        return $res['ok']
            ? back()->with('status', $summary)
            : back()->withErrors(['sms' => $summary]);
    }

    public function previewEmail(Request $request, Q4iSenderService $sender, WhatsAppCloudService $whatsapp)
    {
        $tenant = $this->activeTenant($request);
        $type = $request->query('type', 'outreach');

        if ($type === 'digest') {
            return view('emails.q4i-digest', $sender->buildDigestMetrics($tenant));
        }

        $sampleBody = $tenant->slug === 'eventio'
            ? "Hi Chidi,\n\nWe saw your upcoming event in Lagos and wanted to show you a cleaner way to sell tickets without chasing fake transfer screenshots on WhatsApp.\n\nWith Eventio, every buyer receives a unique signed QR ticket automatically after RexPay confirms cleared funds. Send us your event flyer on WhatsApp and we'll spin up a live preview page in 2 minutes."
            : "Hi Chidinma,\n\nLove what you're building with ML Kicks Lagos! Instead of replying \"DM for price\" all day and risking rejected pay-on-delivery orders, Q4I Social Commerce gives you a free WhatsApp checkout store backed by Escrow Vault.\n\nBuyers pay upfront into the locked vault, automated local & worldwide delivery kicks in, and funds release within 24 hours after the buyer shares their 4-digit delivery PIN.\n\nReply with 2 product photos + prices on WhatsApp and we'll build your live sample storefront in 60 seconds.";

        return view('emails.q4i-outreach', [
            'brandName' => 'Q4I Growth',
            'workspaceName' => $tenant->name,
            'productUrl' => $tenant->product_url,
            'eyebrow' => 'Preview · Customer Outreach',
            'headline' => $tenant->slug === 'eventio'
                ? 'Stop chasing fake transfer screenshots at your gate'
                : 'Turn your WhatsApp DMs into Escrow-protected sales',
            'bodyText' => $sampleBody,
            'highlightText' => $tenant->product_brain['pricing'] ?? null,
            'ctaUrl' => $tenant->product_brain['onboarding_url'] ?? $tenant->product_url,
            'ctaLabel' => $tenant->slug === 'eventio' ? 'Launch Your Event Page' : 'Open Free Storefront',
            'waUrl' => $whatsapp->buildHandoffUrl($tenant, "Hi {$tenant->name}! I saw your email and want to preview a live page."),
        ]);
    }

    public function testEmail(Request $request, Q4iSenderService $sender, WhatsAppCloudService $whatsapp)
    {
        $tenant = $this->activeTenant($request);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:180'],
            'template' => ['nullable', 'in:outreach,digest'],
        ]);

        $template = $data['template'] ?? 'outreach';

        if ($template === 'digest') {
            $metrics = $sender->buildDigestMetrics($tenant);
            $plain = "Q4I Growth Digest · {$tenant->name}\nRevenue today: ₦" . number_format($metrics['revenueToday'], 0) . "\nTotal GMV: ₦" . number_format($metrics['revenueTotal'], 0);
            $res = $sender->sendDigestEmail($tenant, $data['email'], $metrics, $plain);
        } else {
            $body = $tenant->slug === 'eventio'
                ? "Hi there,\n\nThis is a live preview of how Eventio outreach emails look inside Gmail and mobile mail apps.\n\nSend us your event flyer on WhatsApp and we'll build a live QR ticket page backed by RexPay in 2 minutes."
                : "Hi there,\n\nThis is a live preview of how Q4I Social Commerce outreach emails look inside Gmail and mobile mail apps.\n\nBuyers pay upfront into the locked Q4I Escrow Vault, automated local & worldwide delivery kicks in, and funds release 24h after the buyer confirms their 4-digit PIN.";

            $res = $sender->sendEmail(
                toEmail: $data['email'],
                subject: "Q4I Branded Preview — {$tenant->name}",
                body: $body,
                tenant: $tenant,
                waUrl: $whatsapp->buildHandoffUrl($tenant, "Hi {$tenant->name}! Testing the branded email handoff."),
                eyebrow: 'Branded Email Preview',
                headline: $tenant->slug === 'eventio'
                    ? 'Stop chasing fake transfer screenshots at your gate'
                    : 'Sell on WhatsApp. Get Paid Safely.'
            );
        }

        $summary = ($res['simulated'] ?? false)
            ? "Branded {$template} HTML email logged locally ({$res['mailer']} mailer)."
            : ($res['ok'] ? "Branded {$template} HTML email sent to {$data['email']} via {$res['mailer']}!" : 'Email failed: ' . ($res['error'] ?? 'unknown'));

        Q4iSenderService::recordActivity(
            tenant: $tenant,
            category: 'system',
            title: "Test Email ({$template}) → {$data['email']}",
            details: $summary,
            channel: 'email',
            status: $res['ok'] ? 'success' : 'failed'
        );

        return $res['ok']
            ? back()->with('status', $summary)
            : back()->withErrors(['email' => $summary]);
    }

    public function updateSettings(Request $request)
    {
        $tenant = $this->activeTenant($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'product_url' => ['required', 'url', 'max:255'],
            'status' => ['required', 'in:live,sandbox,paused'],
            'currency' => ['required', 'string', 'max:10'],
            'daily_outbound_cap' => ['required', 'integer', 'min:1', 'max:1000'],
            'ai_model_fast' => ['required', 'string', 'max:64'],
            'ai_model_reasoning' => ['required', 'string', 'max:64'],
            'gemini_api_key' => ['nullable', 'string', 'max:255'],
            'whatsapp_phone_number_id' => ['nullable', 'string', 'max:64'],
            'whatsapp_waba_id' => ['nullable', 'string', 'max:64'],
            'whatsapp_display_number' => ['nullable', 'string', 'max:32'],
            'whatsapp_verify_token' => ['nullable', 'string', 'max:128'],
            'whatsapp_access_token' => ['nullable', 'string', 'max:1000'],
            'sender_api_url' => ['nullable', 'url', 'max:255'],
            'sender_api_key' => ['nullable', 'string', 'max:500'],
            'sender_id' => ['nullable', 'string', 'max:32'],
            'at_username' => ['nullable', 'string', 'max:64'],
            'at_sender_transactional' => ['nullable', 'string', 'max:32'],
            'at_sender_promotional' => ['nullable', 'string', 'max:32'],
            'founder_alert_phone' => ['nullable', 'string', 'max:40'],
            'founder_alert_email' => ['nullable', 'email', 'max:180'],
            'external_crm_id' => ['nullable', 'string', 'max:100'],
            'monthly_price_ngn' => ['nullable', 'numeric', 'min:0'],
            'auto_discovery_enabled' => ['nullable', 'boolean'],
            'auto_followup_enabled' => ['nullable', 'boolean'],
            'followup_mode' => ['nullable', 'in:approval_queue,auto_dispatch'],
            'discovery_queries_csv' => ['nullable', 'string', 'max:500'],
            'discovery_cities_csv' => ['nullable', 'string', 'max:500'],
            'discovery_batch_size' => ['nullable', 'integer', 'min:1', 'max:20'],
            'auto_dispatch_discovery' => ['nullable', 'boolean'],
            'outreach_strategy' => ['nullable', 'in:ab_auto,store_preview,tech_audit,standard'],
        ]);

        $parseCsv = fn (?string $csv) => filled($csv)
            ? array_values(array_filter(array_map('trim', explode(',', (string) $csv))))
            : null;

        $updates = [
            'name' => $data['name'],
            'product_url' => $data['product_url'],
            'status' => $data['status'],
            'currency' => strtoupper($data['currency']),
            'daily_outbound_cap' => $data['daily_outbound_cap'],
            'ai_model_fast' => $data['ai_model_fast'],
            'ai_model_reasoning' => $data['ai_model_reasoning'],
            'whatsapp_phone_number_id' => $data['whatsapp_phone_number_id'] ?? null,
            'whatsapp_waba_id' => $data['whatsapp_waba_id'] ?? null,
            'whatsapp_display_number' => $data['whatsapp_display_number'] ?? null,
            'whatsapp_verify_token' => $data['whatsapp_verify_token'] ?? null,
            'sender_api_url' => $data['sender_api_url'] ?? null,
            'sender_id' => $data['sender_id'] ?? null,
            'at_username' => $data['at_username'] ?? null,
            'at_sender_transactional' => $data['at_sender_transactional'] ?? null,
            'at_sender_promotional' => $data['at_sender_promotional'] ?? null,
            'founder_alert_phone' => $data['founder_alert_phone'] ?? null,
            'founder_alert_email' => $data['founder_alert_email'] ?? null,
            'external_crm_id' => $data['external_crm_id'] ?? null,
            'monthly_price_ngn' => $data['monthly_price_ngn'] ?? 0,
            'auto_discovery_enabled' => $request->boolean('auto_discovery_enabled'),
            'auto_followup_enabled' => $request->boolean('auto_followup_enabled'),
            'auto_dispatch_discovery' => $request->boolean('auto_dispatch_discovery'),
            'discovery_batch_size' => (int) ($data['discovery_batch_size'] ?? 10),
            'followup_mode' => $data['followup_mode'] ?? 'approval_queue',
            'outreach_strategy' => $data['outreach_strategy'] ?? 'ab_auto',
            'discovery_queries' => $parseCsv($data['discovery_queries_csv'] ?? null),
            'discovery_cities' => $parseCsv($data['discovery_cities_csv'] ?? null),
        ];

        if (filled($data['gemini_api_key'] ?? null)) {
            $updates['gemini_api_key'] = $data['gemini_api_key'];
        }
        if (filled($data['whatsapp_access_token'] ?? null)) {
            $updates['whatsapp_access_token'] = $data['whatsapp_access_token'];
        }
        if (filled($data['sender_api_key'] ?? null)) {
            $updates['sender_api_key'] = $data['sender_api_key'];
        }

        $tenant->update($updates);

        return back()->with('status', "Saved workspace & gateway settings for {$tenant->name}.");
    }

    public function activity(Request $request)
    {
        $shell = $this->sharedShellData($request);
        $tenant = $shell['activeTenant'];
        $category = $request->query('category', 'all');

        $query = $tenant->activities()->with('lead');
        if ($category !== 'all') {
            $query->where('category', $category);
        }
        $activities = $query->take(60)->get();

        $today = now()->toDateString();
        $todayStats = [
            'actions' => $tenant->activities()->whereDate('created_at', $today)->count(),
            'replies' => $tenant->activities()->where('category', 'closer')->whereDate('created_at', $today)->count(),
            'webhooks' => $tenant->webhookEvents()->whereDate('created_at', $today)->count(),
            'revenue' => (float) $tenant->revenueAttributions()->whereDate('occurred_at', $today)->sum('amount'),
        ];

        return view('app.activity', array_merge($shell, compact('activities', 'category', 'todayStats')));
    }

    public function sendDigest(Request $request, Q4iSenderService $sender, WhatsAppCloudService $whatsapp)
    {
        $tenant = $this->activeTenant($request);
        $result = $sender->sendFounderDigest($tenant, $whatsapp);

        return back()->with('status', 'Founder Progress Digest sent (' . implode(', ', $result['channels']) . ').');
    }

    public function resetDemoData(Request $request)
    {
        $tenant = $this->activeTenant($request);

        DB::transaction(function () use ($tenant) {
            $tenant->revenueAttributions()->delete();
            $tenant->webhookEvents()->delete();
            $tenant->approvalItems()->delete();
            $tenant->messages()->delete();
            $tenant->conversations()->delete();
            $tenant->leads()->delete();
            $tenant->activities()->delete();
        });

        Q4iSenderService::recordActivity(
            tenant: $tenant,
            category: 'system',
            title: 'Workspace Cleared for Live Production',
            details: 'All seeded sample leads, threads, webhooks, and sample revenue were wiped. Ready for real customer data.',
            channel: 'system',
            status: 'success'
        );

        return redirect()->route('app.overview')->with('status', "Cleared all demo data for {$tenant->name}. Workspace is now 100% live & clean!");
    }

    public function storeTenant(Request $request, ProspectAnalyzerService $analyzer)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:100', 'unique:tenants,slug'],
            'product_url' => ['required', 'url', 'max:255'],
            'monthly_price_ngn' => ['nullable', 'numeric', 'min:0'],
            'external_crm_id' => ['nullable', 'string', 'max:100'],
            'auto_study' => ['nullable', 'boolean'],
        ]);

        $slug = Str::slug(($data['slug'] ?? null) ?: $data['name']);
        if (Tenant::where('slug', $slug)->exists()) {
            $slug .= '-' . rand(10, 99);
        }

        $tenant = Tenant::create([
            'name' => $data['name'],
            'slug' => $slug,
            'product_url' => $data['product_url'],
            'status' => 'sandbox',
            'currency' => 'NGN',
            'monthly_price_ngn' => $data['monthly_price_ngn'] ?? 75000,
            'external_crm_id' => $data['external_crm_id'] ?? null,
            'webhook_secret' => 'whsec_' . Str::random(32),
            'whatsapp_verify_token' => 'valtora_verify_' . Str::random(12),
            'daily_outbound_cap' => 40,
            'product_brain' => [
                'positioning' => "Growth & autonomous WhatsApp sales closer workspace for {$data['name']}.",
                'pricing' => 'Configure pricing, fees, and settlement rules in Product Brain.',
                'offer_hook' => 'Instant personalized preview and WhatsApp-first closing.',
                'icp' => 'Nigerian & West African SMEs and digital buyers.',
                'tone' => 'Helpful, crisp, conversion-focused.',
                'onboarding_url' => $data['product_url'],
                'objections' => [],
            ],
        ]);

        $studied = false;
        if ($request->boolean('auto_study')) {
            $study = $analyzer->studyWebsiteForBrain($tenant, $data['product_url']);
            $updates = ['product_brain' => $study['product_brain']];
            if (!empty($study['discovery_queries'])) {
                $updates['discovery_queries'] = $study['discovery_queries'];
            }
            $tenant->update($updates);
            $studied = (bool) $study['fetched'];
        }

        $request->session()->put('valtora_active_tenant_id', $tenant->id);

        return redirect()->route('app.brain')->with('status', $studied
            ? "Created workspace {$tenant->name} ({$tenant->slug}) and auto-studied {$data['product_url']} to populate its Product Brain!"
            : "Created workspace {$tenant->name} ({$tenant->slug}). Complete its Product Brain below!");
    }
}
