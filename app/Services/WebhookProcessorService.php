<?php

namespace App\Services;

use App\Models\ApprovalItem;
use App\Models\Lead;
use App\Models\RevenueAttribution;
use App\Models\Tenant;
use App\Models\WebhookEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class WebhookProcessorService
{
    public function verifySignature(Tenant $tenant, string $rawBody, ?string $signature): bool
    {
        if (!$signature || trim($signature) === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $tenant->webhook_secret);
        $clean = str_starts_with($signature, 'sha256=') ? substr($signature, 7) : $signature;

        return hash_equals($expected, $clean);
    }

    public function process(Tenant $tenant, array $payload, string $idempotencyKey): array
    {
        $existing = WebhookEvent::where('tenant_id', $tenant->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            return [
                'duplicate' => true,
                'event' => $existing,
                'action_taken' => 'Ignored duplicate idempotency key.',
            ];
        }

        $eventType = (string) ($payload['event_type'] ?? 'unknown');
        $attributionRef = $payload['attribution_ref'] ?? null;
        $user = is_array($payload['user'] ?? null) ? $payload['user'] : [];
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $occurredAt = !empty($payload['occurred_at'])
            ? Carbon::parse($payload['occurred_at'])
            : now();

        $lead = $this->upsertLeadFromWebhook($tenant, $user, $data, $attributionRef);

        $event = WebhookEvent::create([
            'tenant_id' => $tenant->id,
            'idempotency_key' => $idempotencyKey,
            'event_type' => $eventType,
            'attribution_ref' => $attributionRef,
            'payload' => $payload,
            'status' => 'processed',
            'processed_at' => now(),
        ]);

        $actionTaken = $this->applyLifecycleRules($tenant, $lead, $event, $eventType, $data, $attributionRef, $occurredAt);

        $event->update(['action_taken' => $actionTaken]);

        Q4iSenderService::recordActivity(
            tenant: $tenant,
            category: in_array($eventType, ['order.paid', 'ticket.order_paid'], true) ? 'revenue' : 'webhook',
            title: "Webhook: {$eventType}",
            details: $actionTaken,
            leadId: $lead->id,
            channel: 'webhook',
            status: 'success',
            meta: ['attribution_ref' => $attributionRef]
        );

        return [
            'duplicate' => false,
            'event' => $event->fresh(),
            'lead' => $lead->fresh(),
            'action_taken' => $actionTaken,
        ];
    }

    protected function upsertLeadFromWebhook(Tenant $tenant, array $user, array $data, ?string $attributionRef): Lead
    {
        $externalId = $user['external_id'] ?? $data['merchant_id'] ?? $data['organizer_id'] ?? null;
        $phone = $user['phone'] ?? $data['attendee_phone'] ?? $data['customer_phone'] ?? null;
        $email = $user['email'] ?? null;

        $lead = null;
        if ($externalId) {
            $lead = Lead::where('tenant_id', $tenant->id)->where('external_user_id', $externalId)->first();
        }
        if (!$lead && $phone) {
            $lead = Lead::where('tenant_id', $tenant->id)->where('phone', $phone)->first();
        }
        if (!$lead && $email) {
            $lead = Lead::where('tenant_id', $tenant->id)->where('email', $email)->first();
        }

        if ($lead) {
            $lead->fill(array_filter([
                'external_user_id' => $externalId ?: $lead->external_user_id,
                'name' => $user['name'] ?? null,
                'phone' => $phone ?: null,
                'email' => $email ?: null,
                'business_name' => $data['business_name'] ?? $data['title'] ?? null,
                'attribution_ref' => $lead->attribution_ref ?: $attributionRef,
            ], fn ($v) => $v !== null && $v !== ''));
            $lead->save();

            return $lead;
        }

        return Lead::create([
            'tenant_id' => $tenant->id,
            'external_user_id' => $externalId,
            'name' => $user['name'] ?? 'Webhook User',
            'business_name' => $data['business_name'] ?? $data['title'] ?? null,
            'phone' => $phone,
            'email' => $email,
            'city' => $data['city'] ?? null,
            'source' => 'webhook',
            'stage' => 'onboarded',
            'attribution_ref' => $attributionRef,
            'autopilot_enabled' => true,
            'metadata' => $data,
        ]);
    }

    protected function applyLifecycleRules(
        Tenant $tenant,
        Lead $lead,
        WebhookEvent $event,
        string $eventType,
        array $data,
        ?string $attributionRef,
        Carbon $occurredAt
    ): string {
        $firstName = explode(' ', trim($lead->name))[0] ?: 'there';

        switch ($eventType) {
            case 'store.created':
                $productsCount = (int) ($data['products_count'] ?? 0);
                if ($productsCount === 0) {
                    ApprovalItem::create([
                        'tenant_id' => $tenant->id,
                        'lead_id' => $lead->id,
                        'type' => 'recovery_nudge',
                        'channel' => 'whatsapp',
                        'title' => "Empty Store Recovery: {$lead->name}",
                        'draft_content' => "Hi {$firstName}! Saw you created your Q4I Social Commerce store, nice move. Reply right here with 2 product photos + prices and we'll help stock your storefront so buyers can pay safely through Escrow Vault today!",
                        'status' => 'pending',
                    ]);
                    $lead->update(['stage' => 'approval_pending']);
                    if ($tenant->auto_followup_enabled) {
                        app(FollowupEngineService::class)->enrollLead($tenant, $lead);
                    }

                    return 'Queued empty-store WhatsApp recovery nudge in Approvals.';
                }
                $lead->update(['stage' => 'onboarded']);

                return 'Marked merchant onboarded with live products.';

            case 'event.draft_created':
                $title = $data['title'] ?? 'your event';
                ApprovalItem::create([
                    'tenant_id' => $tenant->id,
                    'lead_id' => $lead->id,
                    'type' => 'recovery_nudge',
                    'channel' => 'whatsapp',
                    'title' => "Unpublished Event Recovery: {$title}",
                    'draft_content' => "Hi {$firstName}! Your Eventio draft '{$title}' is almost live. Want help setting ticket tiers & RexPay payouts so attendees can start buying QR tickets right away?",
                    'status' => 'pending',
                ]);
                $lead->update(['stage' => 'approval_pending']);
                if ($tenant->auto_followup_enabled) {
                    app(FollowupEngineService::class)->enrollLead($tenant, $lead);
                }

                return 'Queued unpublished-event recovery nudge in Approvals.';

            case 'payout_bank.pending':
                ApprovalItem::create([
                    'tenant_id' => $tenant->id,
                    'lead_id' => $lead->id,
                    'type' => 'recovery_nudge',
                    'channel' => 'whatsapp',
                    'title' => "Bank Setup Nudge: {$lead->name}",
                    'draft_content' => "Quick heads-up {$firstName} — add your Nigerian bank payout details so your Escrow Vault settlements hit automatically within 24h after PIN confirmation (₦50 flat payout): " . ($data['setup_url'] ?? $tenant->product_url),
                    'status' => 'pending',
                ]);

                return 'Queued payout bank setup nudge.';

            case 'order.abandoned':
            case 'ticket.order_abandoned':
                $amount = number_format((float) ($data['amount'] ?? 0), 0);
                ApprovalItem::create([
                    'tenant_id' => $tenant->id,
                    'lead_id' => $lead->id,
                    'type' => 'recovery_nudge',
                    'channel' => 'whatsapp',
                    'title' => "Abandoned Checkout Recovery (₦{$amount})",
                    'draft_content' => "Hi {$firstName}, your ₦{$amount} checkout is still saved. Need help completing payment safely via " . ($tenant->slug === 'eventio' ? 'RexPay?' : 'Q4I Escrow Vault?') . ' ' . ($data['checkout_url'] ?? $tenant->product_url),
                    'status' => 'pending',
                ]);
                if ($tenant->auto_followup_enabled) {
                    app(FollowupEngineService::class)->enrollLead($tenant, $lead);
                }

                return 'Queued abandoned checkout recovery nudge.';

            case 'order.paid':
            case 'ticket.order_paid':
                $amount = (float) ($data['amount'] ?? 0);
                $fee = (float) ($data['platform_fee'] ?? round($amount * 0.015, 2));
                $currency = (string) ($data['currency'] ?? $tenant->currency ?? 'NGN');
                $orderId = (string) ($data['order_id'] ?? ('ord_' . Str::random(10)));

                RevenueAttribution::create([
                    'tenant_id' => $tenant->id,
                    'lead_id' => $lead->id,
                    'webhook_event_id' => $event->id,
                    'external_order_id' => $orderId,
                    'amount' => $amount,
                    'platform_fee' => $fee,
                    'currency' => $currency,
                    'campaign_ref' => $attributionRef ?: $lead->attribution_ref,
                    'occurred_at' => $occurredAt,
                ]);

                $newTotal = (float) $lead->attributed_revenue + $amount;
                $lead->update([
                    'stage' => 'paid',
                    'attributed_revenue' => $newTotal,
                ]);
                app(FollowupEngineService::class)->cancelForLead($lead, 'converted_paid');

                // Cross-sell Q4I CRM & Hosting once a user crosses meaningful GMV
                if ($newTotal >= 100000) {
                    $alreadyQueued = ApprovalItem::where('tenant_id', $tenant->id)
                        ->where('lead_id', $lead->id)
                        ->where('type', 'cross_sell')
                        ->exists();

                    if (!$alreadyQueued) {
                        $formatted = number_format($newTotal, 0);
                        ApprovalItem::create([
                            'tenant_id' => $tenant->id,
                            'lead_id' => $lead->id,
                            'type' => 'cross_sell',
                            'channel' => 'whatsapp',
                            'title' => "Q4I CRM Cross-Sell: {$lead->name} (₦{$formatted} GMV)",
                            'draft_content' => "Congrats {$firstName} on crossing ₦{$formatted} on {$tenant->name}! Want to turn past buyers into repeat revenue automatically with Q4I CRM + a custom domain on host.q4iltd.com?",
                            'status' => 'pending',
                        ]);

                        return "Attributed {$currency} " . number_format($amount, 0) . ' revenue & queued Q4I CRM cross-sell.';
                    }
                }

                return "Attributed {$currency} " . number_format($amount, 0) . ' revenue to lead.';

            case 'merchant.registered':
            case 'organizer.registered':
                $lead->update(['stage' => 'onboarded']);

                return 'Tracked registration and started onboarding monitor.';

            case 'event.published':
            case 'product.added':
                $lead->update(['stage' => 'qualified']);

                return "Activated {$eventType} milestone.";

            case 'payout.completed':
                ApprovalItem::create([
                    'tenant_id' => $tenant->id,
                    'lead_id' => $lead->id,
                    'type' => 'cross_sell',
                    'channel' => 'whatsapp',
                    'title' => "Post-Payout Testimonial Ask: {$lead->name}",
                    'draft_content' => "Hi {$firstName}, hope your payout landed smoothly! Would you mind sharing a 1-line review of {$tenant->name}? We love spotlighting top Nigerian brands.",
                    'status' => 'pending',
                ]);

                return 'Queued post-payout referral/testimonial request.';

            default:
                return "Recorded event {$eventType}.";
        }
    }
}
