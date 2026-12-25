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
        protected WhatsAppCloudService $whatsapp
    ) {
    }

    /**
     * Handle an inbound message from WhatsApp Cloud API, Dashboard Simulator, or Web Widget.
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
        bool $sendViaWhatsApp = true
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
