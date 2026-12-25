<?php

namespace App\Services;

use App\Models\ApprovalItem;
use App\Models\FollowupSequence;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Tenant;
use Illuminate\Support\Carbon;

class FollowupEngineService
{
    public function __construct(
        protected GeminiAgentService $gemini,
        protected WhatsAppCloudService $whatsapp,
        protected Q4iSenderService $sender
    ) {
    }

    /**
     * Enroll a lead into the +2h / +24h / +72h follow-up cadence if eligible.
     */
    public function enrollLead(Tenant $tenant, Lead $lead, ?Carbon $baseTime = null): int
    {
        if ($lead->opted_out || !$lead->autopilot_enabled) {
            return 0;
        }

        if (in_array($lead->stage, ['paid', 'onboarded', 'escalated'], true)) {
            return 0;
        }

        if (!filled($lead->phone) && !filled($lead->email)) {
            return 0;
        }

        $hasActive = FollowupSequence::where('lead_id', $lead->id)
            ->whereIn('status', ['pending', 'queued'])
            ->exists();

        if ($hasActive) {
            return 0;
        }

        $base = $baseTime ? $baseTime->copy() : now();
        $hasWaWindow = $lead->hasOpenWhatsAppWindow($base);

        // Respect Meta's 24h window: only route cold follow-ups to WhatsApp if the window is open
        $step1Channel = ($hasWaWindow && filled($lead->phone))
            ? 'whatsapp'
            : (filled($lead->email) ? 'email' : 'sms');

        $step2Channel = filled($lead->phone)
            ? ($step1Channel === 'sms' && filled($lead->email) ? 'email' : 'sms')
            : 'email';

        $step3Channel = filled($lead->email) ? 'email' : 'sms';

        $steps = [
            ['step' => 1, 'delay_hours' => 2, 'channel' => $step1Channel],
            ['step' => 2, 'delay_hours' => 24, 'channel' => $step2Channel],
            ['step' => 3, 'delay_hours' => 72, 'channel' => $step3Channel],
        ];

        foreach ($steps as $cfg) {
            FollowupSequence::create([
                'tenant_id' => $tenant->id,
                'lead_id' => $lead->id,
                'step_number' => $cfg['step'],
                'channel' => $cfg['channel'],
                'status' => 'pending',
                'scheduled_at' => $base->copy()->addHours($cfg['delay_hours']),
            ]);
        }

        return count($steps);
    }

    /**
     * Cancel all pending or queued follow-ups for a lead (reply, conversion, opt-out, or manual stop).
     */
    public function cancelForLead(Lead $lead, string $reason): int
    {
        return FollowupSequence::where('lead_id', $lead->id)
            ->whereIn('status', ['pending', 'queued'])
            ->update([
                'status' => 'cancelled',
                'cancel_reason' => mb_substr($reason, 0, 120),
                'updated_at' => now(),
            ]);
    }

    /**
     * Process due follow-up steps respecting opt-outs, inbound replies, daily caps, and WAT promo SMS window.
     */
    public function processDueFollowups(?Tenant $onlyTenant = null, ?Carbon $now = null): array
    {
        $clock = $now ? $now->copy() : now();

        $query = FollowupSequence::with(['tenant', 'lead'])
            ->where('status', 'pending')
            ->where('scheduled_at', '<=', $clock)
            ->orderBy('scheduled_at');

        if ($onlyTenant) {
            $query->where('tenant_id', $onlyTenant->id);
        }

        $due = $query->get();

        $stats = [
            'processed' => 0,
            'sent' => 0,
            'queued' => 0,
            'cancelled' => 0,
            'deferred_wat' => 0,
        ];

        $sentTodayCache = [];

        foreach ($due as $seq) {
            $tenant = $seq->tenant;
            $lead = $seq->lead;

            if (!$tenant) {
                continue;
            }

            if (!$onlyTenant && $tenant->status !== 'live') {
                continue;
            }

            if (!$tenant->auto_followup_enabled) {
                continue;
            }

            if (!$lead) {
                $seq->update(['status' => 'cancelled', 'cancel_reason' => 'lead_deleted']);
                $stats['cancelled']++;
                continue;
            }

            if ($lead->opted_out) {
                $seq->update(['status' => 'cancelled', 'cancel_reason' => 'lead_opted_out']);
                $stats['cancelled']++;
                continue;
            }

            if (in_array($lead->stage, ['paid', 'onboarded', 'escalated'], true)) {
                $seq->update(['status' => 'cancelled', 'cancel_reason' => 'stage_' . $lead->stage]);
                $stats['cancelled']++;
                continue;
            }

            if (!$lead->autopilot_enabled) {
                $seq->update(['status' => 'skipped', 'cancel_reason' => 'human_takeover_active']);
                continue;
            }

            $repliedAfterEnroll = Message::where('tenant_id', $tenant->id)
                ->where('direction', 'inbound')
                ->where('created_at', '>=', $seq->created_at)
                ->whereHas('conversation', fn ($q) => $q->where('lead_id', $lead->id))
                ->exists();

            if ($repliedAfterEnroll) {
                $seq->update(['status' => 'cancelled', 'cancel_reason' => 'lead_replied_inbound']);
                $stats['cancelled']++;
                continue;
            }

            if (!isset($sentTodayCache[$tenant->id])) {
                $sentTodayCache[$tenant->id] = ApprovalItem::where('tenant_id', $tenant->id)
                    ->where('status', 'approved')
                    ->whereDate('approved_at', $clock->toDateString())
                    ->count()
                    + FollowupSequence::where('tenant_id', $tenant->id)
                        ->where('status', 'sent')
                        ->whereDate('sent_at', $clock->toDateString())
                        ->count();
            }

            if ($sentTodayCache[$tenant->id] >= $tenant->daily_outbound_cap) {
                continue;
            }

            $body = $seq->message_body ?: $this->gemini->generateFollowupDraft($tenant, $lead, $seq->step_number, $seq->channel);
            $hours = $seq->delayHours();
            $label = $lead->business_name ?: $lead->name;

            if ($tenant->followup_mode === 'auto_dispatch') {
                $dispatchStatus = 'skipped';
                $channel = $seq->channel;

                // Prevent Meta #131047 error: reroute cold WhatsApp follow-ups without an open 24h window
                if ($channel === 'whatsapp' && !$lead->hasOpenWhatsAppWindow($clock)) {
                    $channel = filled($lead->phone) ? 'sms' : (filled($lead->email) ? 'email' : 'whatsapp');
                }

                if ($channel === 'whatsapp' && filled($lead->phone)) {
                    $res = $this->whatsapp->sendTextMessage($tenant, $lead->phone, $body);
                    $dispatchStatus = $res['ok'] ? 'sent' : 'skipped';
                } elseif ($channel === 'sms' && filled($lead->phone)) {
                    $res = $this->sender->sendSms($tenant, $lead->phone, $body, 'promotional', $clock);
                    if (($res['status'] ?? '') === 'scheduled' && !empty($res['scheduled_for'])) {
                        $seq->update([
                            'channel' => $channel,
                            'scheduled_at' => $res['scheduled_for'],
                            'message_body' => $body,
                        ]);
                        $stats['deferred_wat']++;
                        $stats['processed']++;
                        continue;
                    }
                    $dispatchStatus = $res['ok'] ? 'sent' : 'skipped';
                } elseif ($channel === 'email' && filled($lead->email)) {
                    $res = $this->sender->sendEmail(
                        toEmail: $lead->email,
                        subject: "Quick follow-up — {$tenant->name}",
                        body: $body,
                        tenant: $tenant,
                        waUrl: $lead->wa_handoff_url,
                        eyebrow: "Follow-Up Step {$seq->step_number} (+{$hours}h)",
                        headline: "Checking in on {$label}"
                    );
                    $dispatchStatus = $res['ok'] ? 'sent' : 'skipped';
                }

                $seq->update([
                    'channel' => $channel,
                    'status' => $dispatchStatus,
                    'sent_at' => $dispatchStatus === 'sent' ? $clock : null,
                    'message_body' => $body,
                    'cancel_reason' => $dispatchStatus === 'skipped' ? 'dispatch_failed_or_missing_contact' : null,
                ]);

                if ($dispatchStatus === 'sent') {
                    $lead->update(['last_contacted_at' => $clock]);
                    $sentTodayCache[$tenant->id]++;
                    $stats['sent']++;

                    Q4iSenderService::recordActivity(
                        tenant: $tenant,
                        category: 'followup',
                        title: "Auto Follow-Up Step {$seq->step_number} (+{$hours}h): {$label}",
                        details: "Dispatched via {$channel}.",
                        leadId: $lead->id,
                        channel: $channel,
                        status: 'success'
                    );
                }
            } else {
                // Safe default: route due follow-ups into Human-in-the-Loop Approvals queue
                ApprovalItem::create([
                    'tenant_id' => $tenant->id,
                    'lead_id' => $lead->id,
                    'type' => 'followup_step',
                    'channel' => $seq->channel,
                    'title' => "Follow-Up Step {$seq->step_number} (+{$hours}h): {$label}",
                    'draft_content' => $body,
                    'status' => 'pending',
                ]);

                $seq->update([
                    'status' => 'queued',
                    'message_body' => $body,
                ]);
                $stats['queued']++;

                Q4iSenderService::recordActivity(
                    tenant: $tenant,
                    category: 'followup',
                    title: "Queued Follow-Up Step {$seq->step_number} (+{$hours}h): {$label}",
                    details: "Placed in Approvals queue ({$seq->channel}).",
                    leadId: $lead->id,
                    channel: $seq->channel,
                    status: 'pending'
                );
            }

            $stats['processed']++;
        }

        return $stats;
    }
}
