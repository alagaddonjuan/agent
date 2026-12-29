<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Tenant;

class CloserOrchestratorService
{
    public function __construct(
        protected GeminiAgentService $gemini,
        protected WhatsAppCloudService $whatsapp,
        protected FollowupEngineService $followups,
        protected Q4iSenderService $sender
    ) {
    }

    /**
     * Handle an inbound message from WhatsApp Cloud API, Email (IMAP), Dashboard Simulator, or Web Widget.
     */
    public function handleInbound(
        Tenant $tenant,
        string $channel,
        string $body,
        ?string $phone = null,
        ?string $name = null,
        ?string $externalMessageId = null,
        ?string $externalThreadId = null,
        ?Lead $existingLead = null,
        ?Conversation $existingConversation = null,
        ?array $media = null,
        bool $sendViaWhatsApp = true,
        ?string $replySubject = null,
        bool $sendViaEmail = true
    ): array {
        $lead = $existingLead;
        if (!$lead) {
            if ($phone) {
                $lead = Lead::where('tenant_id', $tenant->id)->where('phone', $phone)->first();
            }
            if (!$lead && $externalThreadId) {
                $conv = Conversation::where('tenant_id', $tenant->id)
                    ->where('external_thread_id', $externalThreadId)
                    ->first();
                $lead = $conv?->lead;
            }
            if (!$lead) {
                $lead = Lead::create([
                    'tenant_id' => $tenant->id,
                    'name' => $name ?: 'Inbound Prospect',
                    'phone' => $phone,
                    'source' => $channel === 'widget' ? 'web_widget' : 'whatsapp_inbound',
                    'stage' => 'conversing',
                    'autopilot_enabled' => true,
                    'attribution_ref' => $channel === 'widget' ? 'widget_live' : 'wa_inbound',
                ]);
            }
        }

        $conversation = $existingConversation ?: Conversation::firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'lead_id' => $lead->id,
                'channel' => $channel,
            ],
            [
                'status' => 'ai_active',
                'external_thread_id' => $externalThreadId ?: ($phone ?: 'lead_' . $lead->id),
                'last_message_at' => now(),
                'window_expires_at' => now()->addHours(24),
            ]
        );

        $inbound = Message::create([
            'conversation_id' => $conversation->id,
            'tenant_id' => $tenant->id,
            'direction' => 'inbound',
            'sender_type' => 'lead',
            'body' => $body,
            'media_type' => $media['type'] ?? null,
            'media_url' => $media['url'] ?? null,
            'external_message_id' => $externalMessageId,
            'delivery_status' => 'received',
        ]);

        $conversation->update([
            'last_message_at' => now(),
            'window_expires_at' => now()->addHours(24),
        ]);

        $lead->update(['last_contacted_at' => now()]);

        // Any inbound message cancels pending follow-up nudges immediately
        $this->followups->cancelForLead($lead, 'lead_replied_inbound');

        // Honor STOP / unsubscribe opt-out requests immediately
        $normalizedText = strtolower(trim((string) preg_replace('/[^a-z0-9\s\'-]+/i', '', $body)));
        $optOutKeywords = ['stop', 'unsubscribe', 'opt out', 'opt-out', 'remove me', "don't text me", 'do not message'];
        if (in_array($normalizedText, $optOutKeywords, true)) {
            $lead->update([
                'opted_out' => true,
                'autopilot_enabled' => false,
            ]);
            $this->followups->cancelForLead($lead, 'lead_opted_out');
            $conversation->update(['status' => 'human_takeover']);

            $confirmText = "You're unsubscribed from {$tenant->name} follow-ups. We won't message you again — reply anytime if you ever need help.";
            $deliveryStatus = 'simulated';
            $outboundExternalId = null;

            if ($channel === 'whatsapp' && $sendViaWhatsApp && $lead->phone) {
                $sendResult = $this->whatsapp->sendTextMessage($tenant, $lead->phone, $confirmText);
                $deliveryStatus = $sendResult['status'];
                $outboundExternalId = $sendResult['external_message_id'];
            } elseif ($channel === 'email' && $sendViaEmail && filled($lead->email)) {
                $subj = $replySubject ? (str_starts_with(strtolower($replySubject), 're:') ? $replySubject : "Re: {$replySubject}") : "Re: {$tenant->name}";
                $sendResult = $this->sender->sendEmail(
                    toEmail: $lead->email,
                    subject: $subj,
                    body: $confirmText,
                    tenant: $tenant,
                    eyebrow: 'Unsubscribed',
                    headline: "You've been removed"
                );
                $deliveryStatus = $sendResult['status'] ?? ($sendResult['ok'] ? 'sent' : 'failed');
            } elseif ($channel === 'widget') {
                $deliveryStatus = 'delivered';
            }

            $outbound = Message::create([
                'conversation_id' => $conversation->id,
                'tenant_id' => $tenant->id,
                'direction' => 'outbound',
                'sender_type' => 'ai_agent',
                'body' => $confirmText,
                'external_message_id' => $outboundExternalId,
                'delivery_status' => $deliveryStatus,
            ]);

            Q4iSenderService::recordActivity(
                tenant: $tenant,
                category: 'system',
                title: "Opt-Out Honored: {$lead->name}",
                details: 'Lead replied with opt-out keyword; all follow-ups cancelled and autopilot paused.',
                leadId: $lead->id,
                channel: $channel,
                status: 'warning'
            );

            return [
                'lead' => $lead->fresh(),
                'conversation' => $conversation->fresh(),
                'inbound' => $inbound,
                'outbound' => $outbound,
                'ai_skipped' => true,
                'reason' => 'lead_opted_out',
            ];
        }

        // Respect Human Takeover / Autopilot pause
        if ($conversation->status === 'human_takeover' || !$lead->autopilot_enabled) {
            return [
                'lead' => $lead->fresh(),
                'conversation' => $conversation->fresh(),
                'inbound' => $inbound,
                'outbound' => null,
                'ai_skipped' => true,
                'reason' => 'human_takeover_active',
            ];
        }

        $ai = $this->gemini->generateCloserReply($tenant, $lead, $conversation, $body, $media);

        $deliveryStatus = 'simulated';
        $outboundExternalId = null;

        if ($channel === 'whatsapp' && $sendViaWhatsApp && $lead->phone) {
            $sendResult = $this->whatsapp->sendTextMessage($tenant, $lead->phone, $ai['reply']);
            $deliveryStatus = $sendResult['status'];
            $outboundExternalId = $sendResult['external_message_id'];
        } elseif ($channel === 'email' && $sendViaEmail && filled($lead->email)) {
            $subj = $replySubject ? (str_starts_with(strtolower($replySubject), 're:') ? $replySubject : "Re: {$replySubject}") : "Re: {$tenant->name}";
            $sendResult = $this->sender->sendEmail(
                toEmail: $lead->email,
                subject: $subj,
                body: $ai['reply'],
                tenant: $tenant,
                waUrl: $this->whatsapp->buildHandoffUrl($tenant, "Hi {$tenant->name}! Continuing our email conversation."),
                eyebrow: 'Reply from Q4I Closer',
                headline: $subj
            );
            $deliveryStatus = $sendResult['status'] ?? ($sendResult['ok'] ? 'sent' : 'failed');
        } elseif ($channel === 'widget') {
            $deliveryStatus = 'delivered';
        }

        $outbound = Message::create([
            'conversation_id' => $conversation->id,
            'tenant_id' => $tenant->id,
            'direction' => 'outbound',
            'sender_type' => 'ai_agent',
            'body' => $ai['reply'],
            'ai_metadata' => [
                'model' => $ai['model'],
                'sandbox_mode' => $ai['sandbox_mode'],
                'intent' => $ai['intent'],
                'detected_objection' => $ai['detected_objection'],
                'recommended_stage' => $ai['recommended_stage'],
                'should_escalate' => $ai['should_escalate'],
            ],
            'external_message_id' => $outboundExternalId,
            'delivery_status' => $deliveryStatus,
        ]);

        $leadUpdates = [
            'last_contacted_at' => now(),
        ];

        if ($ai['should_escalate']) {
            $leadUpdates['escalated_to_human'] = true;
            $leadUpdates['stage'] = 'escalated';
            $conversation->update(['status' => 'escalated']);
        } elseif (!in_array($lead->stage, ['paid', 'onboarded'], true) && !empty($ai['recommended_stage'])) {
            $leadUpdates['stage'] = $ai['recommended_stage'];
        }

        $lead->update($leadUpdates);
        $conversation->update(['last_message_at' => now()]);

        Q4iSenderService::recordActivity(
            tenant: $tenant,
            category: $ai['should_escalate'] ? 'escalation' : 'closer',
            title: $ai['should_escalate']
                ? "VIP Escalation: {$lead->name}"
                : "Q4I Closer replied to {$lead->name}",
            details: "Inbound: \"{$body}\" → Intent: {$ai['intent']}",
            leadId: $lead->id,
            channel: $channel,
            status: $ai['should_escalate'] ? 'warning' : 'success',
            meta: ['intent' => $ai['intent'], 'objection' => $ai['detected_objection']]
        );

        return [
            'lead' => $lead->fresh(),
            'conversation' => $conversation->fresh(),
            'inbound' => $inbound,
            'outbound' => $outbound,
            'ai_skipped' => false,
            'ai_result' => $ai,
            'wa_handoff_url' => $this->whatsapp->buildHandoffUrl(
                $tenant,
                "Hi {$tenant->name}! Continuing our chat: {$body}"
            ),
        ];
    }
}
