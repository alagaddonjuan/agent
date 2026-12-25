<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\CloserOrchestratorService;
use App\Services\WebhookProcessorService;
use App\Services\WhatsAppCloudService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ApiController extends Controller
{
    /**
     * HMAC-SHA256 verified, idempotent Q4I lifecycle webhook receiver.
     */
    public function receiveWebhook(Request $request, Tenant $tenant, WebhookProcessorService $processor): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-Q4I-Signature');

        if (!$processor->verifySignature($tenant, $rawBody, $signature)) {
            return response()->json([
                'ok' => false,
                'error' => 'Invalid or missing X-Q4I-Signature HMAC header.',
            ], 401);
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            return response()->json(['ok' => false, 'error' => 'Malformed JSON payload.'], 422);
        }

        $idempotencyKey = (string) ($request->header('X-Idempotency-Key') ?: ($payload['event_id'] ?? Str::uuid()));
        $result = $processor->process($tenant, $payload, $idempotencyKey);

        return response()->json([
            'ok' => true,
            'duplicate' => $result['duplicate'],
            'event_id' => $result['event']->id,
            'event_type' => $result['event']->event_type,
            'action_taken' => $result['action_taken'],
        ]);
    }

    /**
     * Meta WhatsApp Business Cloud API webhook verification challenge.
     */
    public function verifyWhatsApp(Request $request)
    {
        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $token = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));

        if ($mode === 'subscribe' && $token) {
            $globalVerify = \App\Models\PlatformSetting::current()->whatsapp_verify_token;
            $matched = Tenant::where('whatsapp_verify_token', $token)->exists()
                || ($globalVerify && hash_equals($globalVerify, $token))
                || $token === config('valtora.crm_api_token');

            if ($matched) {
                return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
            }
        }

        return response('Forbidden', 403);
    }

    /**
     * Meta WhatsApp Business Cloud API inbound messages router.
     */
    public function receiveWhatsApp(
        Request $request,
        WhatsAppCloudService $whatsapp,
        CloserOrchestratorService $orchestrator
    ): JsonResponse {
        $messages = $whatsapp->parseInboundPayload($request->all());
        $processed = 0;

        foreach ($messages as $msg) {
            $tenant = null;
            if (!empty($msg['phone_number_id'])) {
                $tenant = Tenant::where('whatsapp_phone_number_id', $msg['phone_number_id'])->first();
            }
            $tenant = $tenant ?: Tenant::where('status', 'live')->first();
            if (!$tenant) {
                continue;
            }

            $orchestrator->handleInbound(
                tenant: $tenant,
                channel: 'whatsapp',
                body: $msg['text'],
                phone: $msg['from'],
                name: $msg['profile_name'],
                externalMessageId: $msg['message_id'],
                media: $msg['media_type'] ? ['type' => $msg['media_type']] : null,
                sendViaWhatsApp: true
            );
            $processed++;
        }

        return response()->json(['ok' => true, 'processed' => $processed]);
    }

    /**
     * CORS-friendly Embeddable Web Sales Concierge Widget message handler.
     */
    public function widgetMessage(Request $request, Tenant $tenant, CloserOrchestratorService $orchestrator): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'session_id' => ['nullable', 'string', 'max:80'],
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        $sessionId = $data['session_id'] ?? ('w_' . Str::random(12));
        $result = $orchestrator->handleInbound(
            tenant: $tenant,
            channel: 'widget',
            body: $data['message'],
            phone: $data['phone'] ?? null,
            name: $data['name'] ?? 'Website Visitor',
            externalThreadId: $sessionId,
            sendViaWhatsApp: false
        );

        return response()->json([
            'ok' => true,
            'session_id' => $sessionId,
            'reply' => $result['outbound']?->body ?? 'A specialist will reply shortly.',
            'wa_handoff_url' => $result['wa_handoff_url'] ?? null,
            'sandbox_mode' => $result['ai_result']['sandbox_mode'] ?? true,
        ])->withHeaders([
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Headers' => 'Content-Type',
        ]);
    }

    /**
     * CRM Provisioning & Resale API (for future crm.q4iltd.com integration).
     */
    public function crmListTenants(Request $request): JsonResponse
    {
        if (!$this->authorizeCrm($request)) {
            return response()->json(['ok' => false, 'error' => 'Unauthorized CRM token.'], 401);
        }

        $tenants = Tenant::orderBy('id')->get()->map(fn (Tenant $t) => [
            'id' => $t->id,
            'name' => $t->name,
            'slug' => $t->slug,
            'status' => $t->status,
            'product_url' => $t->product_url,
            'external_crm_id' => $t->external_crm_id,
            'monthly_price_ngn' => (float) $t->monthly_price_ngn,
            'currency' => $t->currency,
            'leads_count' => $t->leads()->count(),
            'attributed_revenue' => (float) $t->revenueAttributions()->sum('amount'),
        ]);

        return response()->json(['ok' => true, 'tenants' => $tenants]);
    }

    public function crmCreateTenant(Request $request): JsonResponse
    {
        if (!$this->authorizeCrm($request)) {
            return response()->json(['ok' => false, 'error' => 'Unauthorized CRM token.'], 401);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:100', 'unique:tenants,slug'],
            'product_url' => ['required', 'url', 'max:255'],
            'external_crm_id' => ['required', 'string', 'max:100'],
            'monthly_price_ngn' => ['nullable', 'numeric', 'min:0'],
            'positioning' => ['nullable', 'string', 'max:1000'],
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
            'external_crm_id' => $data['external_crm_id'],
            'monthly_price_ngn' => $data['monthly_price_ngn'] ?? 75000,
            'webhook_secret' => 'whsec_' . Str::random(32),
            'whatsapp_verify_token' => 'valtora_verify_' . Str::random(12),
            'product_brain' => [
                'positioning' => $data['positioning'] ?? "Autonomous sales closer for {$data['name']}.",
                'pricing' => 'Provisioned via Q4I CRM.',
                'offer_hook' => 'Instant WhatsApp onboarding.',
                'icp' => 'Nigeria / West Africa buyers.',
                'tone' => 'Helpful, direct, mobile-first.',
                'onboarding_url' => $data['product_url'],
                'objections' => [],
            ],
        ]);

        return response()->json([
            'ok' => true,
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status,
                'external_crm_id' => $tenant->external_crm_id,
                'monthly_price_ngn' => (float) $tenant->monthly_price_ngn,
                'webhook_url' => url("/api/v1/webhooks/{$tenant->slug}"),
                'widget_url' => url("/widget/{$tenant->slug}.js"),
            ],
        ], 201);
    }

    public function crmTenantSummary(Request $request, Tenant $tenant): JsonResponse
    {
        if (!$this->authorizeCrm($request)) {
            return response()->json(['ok' => false, 'error' => 'Unauthorized CRM token.'], 401);
        }

        return response()->json([
            'ok' => true,
            'tenant' => $tenant->slug,
            'status' => $tenant->status,
            'external_crm_id' => $tenant->external_crm_id,
            'monthly_price_ngn' => (float) $tenant->monthly_price_ngn,
            'metrics' => [
                'leads_total' => $tenant->leads()->count(),
                'leads_paid' => $tenant->leads()->where('stage', 'paid')->count(),
                'conversations_total' => $tenant->conversations()->count(),
                'pending_approvals' => $tenant->approvalItems()->where('status', 'pending')->count(),
                'attributed_revenue' => (float) $tenant->revenueAttributions()->sum('amount'),
                'platform_fees' => (float) $tenant->revenueAttributions()->sum('platform_fee'),
                'currency' => $tenant->currency,
            ],
        ]);
    }

    protected function authorizeCrm(Request $request): bool
    {
        $expected = (string) config('valtora.crm_api_token');
        if ($expected === '') {
            return false;
        }

        $provided = $request->bearerToken() ?: $request->header('X-Valtora-CRM-Token');

        return is_string($provided) && hash_equals($expected, $provided);
    }
}
