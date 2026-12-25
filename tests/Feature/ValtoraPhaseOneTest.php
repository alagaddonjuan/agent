<?php

namespace Tests\Feature;

use App\Models\ApprovalItem;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\RevenueAttribution;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\ValtoraSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ValtoraPhaseOneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ValtoraSeeder::class);
    }

    public function test_public_landing_login_and_dashboard_pages_render_with_q4i_theme(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Q4I Growth')
            ->assertSee('q4i-logo-white-sm.png')
            ->assertSee('Q4I Neural Engine')
            ->assertSee('valtora-q4i-skin.css')
            ->assertSee('valtora-landing.js')
            ->assertDontSee('Gemini', false)
            ->assertDontSee('Valtora —', false);

        $this->get('/login')->assertOk()
            ->assertSee('Q4I Growth')
            ->assertSee('q4i-logo-white.png')
            ->assertSee('Q4I Neural Engine')
            ->assertDontSee('Gemini', false);

        // Guest redirected from /app to /login
        $this->get('/app')->assertRedirect('/login');

        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();

        $pages = ['/app', '/app/leads', '/app/leads?tab=approvals', '/app/inbox', '/app/activity', '/app/brain', '/app/webhooks', '/app/settings'];
        foreach ($pages as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertSee('q4i-logo-white-sm.png');
        }
    }

    public function test_workspace_switching_and_new_tenant_creation(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $eventio = Tenant::where('slug', 'eventio')->firstOrFail();

        $this->actingAs($admin)
            ->post('/app/tenant/switch', ['tenant_id' => $eventio->id])
            ->assertRedirect();

        $this->actingAs($admin)
            ->get('/app')
            ->assertOk()
            ->assertSee('Eventio');

        $this->actingAs($admin)
            ->post('/app/tenants', [
                'name' => 'Q4I Hosting',
                'slug' => 'hosting',
                'product_url' => 'https://host.q4iltd.com',
                'monthly_price_ngn' => 95000,
                'external_crm_id' => 'crm_host_01',
            ])
            ->assertRedirect('/app/brain');

        $this->assertDatabaseHas('tenants', ['slug' => 'hosting', 'external_crm_id' => 'crm_host_01']);
    }

    public function test_lead_creation_ai_scoring_and_approval_flow(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();

        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $social->id]);

        $this->actingAs($admin)->post('/app/leads', [
            'name' => 'Oluwaseun Ade',
            'business_name' => 'Seun Fits',
            'phone' => '+2348091112233',
            'social_handle' => '@seunfits',
            'city' => 'Lagos',
            'source' => 'instagram_signal',
            'auto_score' => '1',
        ])->assertRedirect('/app/leads');

        $lead = Lead::where('phone', '+2348091112233')->firstOrFail();
        $this->assertNotNull($lead->ai_grade);
        $this->assertGreaterThan(60, $lead->ai_score);
        $this->assertStringContainsString('wa.me/', (string) $lead->wa_handoff_url);

        $approval = ApprovalItem::where('lead_id', $lead->id)->where('status', 'pending')->firstOrFail();
        $this->actingAs($admin)->post("/app/approvals/{$approval->id}", [
            'action' => 'approve',
            'draft_content' => $approval->draft_content,
        ])->assertRedirect();

        $this->assertEquals('approved', $approval->fresh()->status);
    }

    public function test_whatsapp_closer_simulator_reply_escalation_and_human_takeover(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();

        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $social->id]);

        // Fake alert objection -> AI replies with Escrow Vault & 4-digit PIN
        $this->actingAs($admin)->post('/app/inbox/simulate', [
            'prospect_name' => 'Funmi Test',
            'prospect_phone' => '+2348039998877',
            'message' => 'How do I stop buyers from sending fake transfer alerts?',
            'media_type' => 'none',
        ])->assertRedirect();

        $lead = Lead::where('phone', '+2348039998877')->firstOrFail();
        $conv = Conversation::where('lead_id', $lead->id)->firstOrFail();
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conv->id,
            'sender_type' => 'ai_agent',
        ]);

        // Trigger escalation
        $this->actingAs($admin)->post('/app/inbox/simulate', [
            'conversation_id' => $conv->id,
            'message' => 'Please let me speak to a human rep about bulk enterprise pricing',
        ])->assertRedirect();

        $this->assertEquals('escalated', $conv->fresh()->status);
        $this->assertTrue($lead->fresh()->escalated_to_human);

        // Human rep replies -> sets human_takeover and disables autopilot
        $this->actingAs($admin)->post("/app/inbox/{$conv->id}/reply", [
            'body' => 'Hi Funmi, Tunde from Q4I Lagos here — happy to help!',
        ])->assertRedirect();

        $this->assertEquals('human_takeover', $conv->fresh()->status);
        $this->assertFalse($lead->fresh()->autopilot_enabled);

        // Toggle back to AI active
        $this->actingAs($admin)->post("/app/inbox/{$conv->id}/toggle-autopilot")->assertRedirect();
        $this->assertEquals('ai_active', $conv->fresh()->status);
    }

    public function test_signed_hmac_webhook_receiver_idempotency_and_revenue_attribution(): void
    {
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $url = '/api/v1/webhooks/social-commerce';

        $payloadEmpty = json_encode([
            'event_id' => 'evt_test_empty_1',
            'event_type' => 'store.created',
            'occurred_at' => now()->toIso8601String(),
            'tenant' => 'social-commerce',
            'attribution_ref' => 'ig_test_campaign',
            'user' => ['external_id' => 'u_wh_1', 'name' => 'Kemi Test', 'phone' => '+2348080001111'],
            'data' => ['store_id' => 'str_1', 'business_name' => 'Kemi Store', 'products_count' => 0],
        ]);

        // Missing/invalid HMAC rejected with 401
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json'], $payloadEmpty)
            ->assertStatus(401);

        $sig = hash_hmac('sha256', $payloadEmpty, $social->webhook_secret);

        // Valid HMAC accepted & queues recovery nudge
        $this->call('POST', $url, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_Q4I_SIGNATURE' => $sig,
            'HTTP_X_IDEMPOTENCY_KEY' => 'idem_store_1',
        ], $payloadEmpty)->assertOk()->assertJson(['ok' => true, 'duplicate' => false]);

        $this->assertDatabaseHas('approval_items', [
            'tenant_id' => $social->id,
            'type' => 'recovery_nudge',
            'title' => 'Empty Store Recovery: Kemi Test',
        ]);

        // Duplicate idempotency key deduplicated cleanly
        $this->call('POST', $url, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_Q4I_SIGNATURE' => $sig,
            'HTTP_X_IDEMPOTENCY_KEY' => 'idem_store_1',
        ], $payloadEmpty)->assertOk()->assertJson(['ok' => true, 'duplicate' => true]);

        // Paid order webhook attributes revenue & promotes lead
        $payloadPaid = json_encode([
            'event_id' => 'evt_test_paid_1',
            'event_type' => 'order.paid',
            'occurred_at' => now()->toIso8601String(),
            'tenant' => 'social-commerce',
            'attribution_ref' => 'ig_test_campaign',
            'user' => ['external_id' => 'u_wh_1', 'name' => 'Kemi Test', 'phone' => '+2348080001111'],
            'data' => ['order_id' => 'ORD-TEST-99', 'amount' => 150000, 'platform_fee' => 2250, 'currency' => 'NGN'],
        ]);
        $sigPaid = hash_hmac('sha256', $payloadPaid, $social->webhook_secret);

        $this->call('POST', $url, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_Q4I_SIGNATURE' => $sigPaid,
            'HTTP_X_IDEMPOTENCY_KEY' => 'idem_paid_1',
        ], $payloadPaid)->assertOk()->assertJson(['ok' => true, 'duplicate' => false]);

        $this->assertDatabaseHas('revenue_attributions', ['external_order_id' => 'ORD-TEST-99', 'amount' => 150000]);
        $this->assertEquals('paid', Lead::where('external_user_id', 'u_wh_1')->firstOrFail()->stage);
    }

    public function test_meta_whatsapp_webhook_verify_and_inbound_routing(): void
    {
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $social->update(['whatsapp_phone_number_id' => '123456789012345']);

        $this->get('/api/v1/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=' . $social->whatsapp_verify_token . '&hub.challenge=CHALLENGE_OK')
            ->assertOk()
            ->assertSee('CHALLENGE_OK');

        $this->postJson('/api/v1/whatsapp/webhook', [
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'metadata' => ['phone_number_id' => '123456789012345'],
                        'contacts' => [['wa_id' => '2348090002222', 'profile' => ['name' => 'Ibrahim WA']]],
                        'messages' => [[
                            'from' => '2348090002222',
                            'id' => 'wamid.test.123',
                            'type' => 'text',
                            'text' => ['body' => 'How much is the monthly fee?'],
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk()->assertJson(['ok' => true, 'processed' => 1]);

        $this->assertDatabaseHas('leads', ['tenant_id' => $social->id, 'phone' => '+2348090002222']);
    }

    public function test_embeddable_widget_and_crm_provisioning_api(): void
    {
        $this->get('/widget/social-commerce.js')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=utf-8')
            ->assertSee('Q4I Social Commerce');

        $this->postJson('/api/v1/widget/social-commerce/message', [
            'message' => 'What is the fee per order?',
            'session_id' => 'sess_abc123',
        ])->assertOk()->assertJson(['ok' => true])->assertJsonStructure(['reply', 'wa_handoff_url']);

        // CRM API requires valid Bearer token
        $this->getJson('/api/v1/crm/tenants')->assertStatus(401);

        $token = config('valtora.crm_api_token');
        $this->withToken($token)->postJson('/api/v1/crm/tenants', [
            'name' => 'Lekki Fashion Co',
            'product_url' => 'https://lekkifashion.ng',
            'external_crm_id' => 'crm_ext_889',
            'monthly_price_ngn' => 120000,
        ])->assertStatus(201)->assertJson(['ok' => true]);

        $this->withToken($token)->getJson('/api/v1/crm/tenants/lekki-fashion-co/summary')
            ->assertOk()
            ->assertJson(['ok' => true, 'external_crm_id' => 'crm_ext_889']);
    }

    public function test_founder_digest_activity_log_and_demo_reset(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();

        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $social->id]);

        $this->actingAs($admin)->post('/app/activity/digest')->assertRedirect();
        $this->assertDatabaseHas('agent_activities', [
            'tenant_id' => $social->id,
            'category' => 'digest',
        ]);

        $this->actingAs($admin)->post('/app/settings/reset-demo')->assertRedirect('/app');
        $this->assertEquals(0, $social->leads()->count());
        $this->assertEquals(0, $social->revenueAttributions()->count());
        $this->assertDatabaseHas('tenants', ['id' => $social->id, 'slug' => 'social-commerce']);
        $this->assertDatabaseHas('agent_activities', [
            'tenant_id' => $social->id,
            'category' => 'system',
        ]);
    }

    public function test_africastalking_wat_promo_window_phone_normalization_and_diagnostics(): void
    {
        $sender = app(\App\Services\Q4iSenderService::class);
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();

        // Nigerian phone normalization
        $this->assertEquals('+2348031234567', $sender->normalizePhone('08031234567'));
        $this->assertEquals('+2348091234567', $sender->normalizePhone('8091234567'));

        // 10:00 PM WAT (21:00 UTC) -> Promotional held for next 08:05 WAT; Transactional allowed 24/7
        $nightWat = \Illuminate\Support\Carbon::create(2026, 12, 25, 22, 0, 0, 'Africa/Lagos');
        $promoNight = $sender->sendSms($social, '08031234567', 'Promo pitch', 'promotional', $nightWat);
        $this->assertEquals('scheduled', $promoNight['status']);
        $this->assertEquals('08:05', $promoNight['scheduled_for']->copy()->timezone('Africa/Lagos')->format('H:i'));

        $txnNight = $sender->sendSms($social, '08031234567', 'OTP / recovery', 'transactional', $nightWat);
        $this->assertEquals('simulated', $txnNight['status']);

        // 11:00 AM WAT -> Promotional proceeds
        $dayWat = \Illuminate\Support\Carbon::create(2026, 12, 25, 11, 0, 0, 'Africa/Lagos');
        $promoDay = $sender->sendSms($social, '08031234567', 'Promo pitch', 'promotional', $dayWat);
        $this->assertEquals('simulated', $promoDay['status']);

        // Diagnostic endpoints & artisan command
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $social->id]);

        $this->actingAs($admin)->post('/app/settings/test-sms', [
            'phone' => '08031234567',
            'sms_type' => 'transactional',
        ])->assertRedirect();

        $this->actingAs($admin)->post('/app/settings/test-email', [
            'email' => 'hello@q4iltd.com',
            'template' => 'outreach',
        ])->assertRedirect();

        $this->actingAs($admin)->post('/app/settings/test-email', [
            'email' => 'hello@q4iltd.com',
            'template' => 'digest',
        ])->assertRedirect();

        $this->actingAs($admin)->get('/app/settings/email-preview?type=outreach')
            ->assertOk()
            ->assertSee('q4i-logo-white-sm.png')
            ->assertSee('#0878F8', false)
            ->assertSee('Q4I Social Commerce');

        $this->actingAs($admin)->get('/app/settings/email-preview?type=digest')
            ->assertOk()
            ->assertSee('q4i-logo-white-sm.png')
            ->assertSee('Daily Digest')
            ->assertSee('Total Workspace GMV');

        $this->artisan('q4i:dispatch-scheduled-sms')->assertExitCode(0);
    }

    public function test_global_platform_defaults_inheritance_and_workspace_override(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $eventio = Tenant::where('slug', 'eventio')->firstOrFail();

        // Save Global Q4I Defaults once
        $this->actingAs($admin)->post('/app/settings/global', [
            'ai_model_fast' => 'gemini-3.6-flash',
            'ai_model_reasoning' => 'gemini-3.6-flash',
            'gemini_api_key' => 'test-global-engine-key-123',
            'at_username' => 'q4gl-ml',
            'at_api_url' => 'https://api.africastalking.com/version1/messaging',
            'at_api_key' => 'test-global-at-key-456',
            'at_sender_transactional' => 'Q4ITXN',
            'at_sender_promotional' => 'Q4IPROMO',
            'founder_alert_phone' => '+2348091234567',
            'founder_alert_email' => 'founder@q4iltd.com',
        ])->assertRedirect('/app/settings?scope=global');

        // Both workspaces immediately inherit Global Defaults
        $this->assertTrue($social->fresh()->isGeminiLive());
        $this->assertTrue($eventio->fresh()->isGeminiLive());
        $this->assertTrue($social->fresh()->isSenderLive());
        $this->assertTrue($eventio->fresh()->isSenderLive());
        $this->assertEquals('Q4ITXN', $social->fresh()->effectiveAtSenderTransactional());
        $this->assertEquals('Q4IPROMO', $eventio->fresh()->effectiveAtSenderPromotional());
        $this->assertEquals('+2348091234567', $eventio->fresh()->effectiveFounderPhone());

        // Override only Eventio's promotional Sender ID
        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $eventio->id]);
        $this->actingAs($admin)->post('/app/settings', [
            'name' => 'Eventio',
            'product_url' => 'https://eventio.website',
            'status' => 'sandbox',
            'currency' => 'NGN',
            'daily_outbound_cap' => 30,
            'ai_model_fast' => 'gemini-3.6-flash',
            'ai_model_reasoning' => 'gemini-3.6-flash',
            'at_sender_promotional' => 'EVENTIO',
        ])->assertRedirect();

        $this->assertEquals('EVENTIO', $eventio->fresh()->effectiveAtSenderPromotional());
        $this->assertEquals('Q4IPROMO', $social->fresh()->effectiveAtSenderPromotional());

        // Both settings tabs render HTTP 200
        $this->actingAs($admin)->get('/app/settings?scope=global')->assertOk()->assertSee('Global Q4I Platform Defaults');
        $this->actingAs($admin)->get('/app/settings?scope=workspace')->assertOk()->assertSee('Inheriting Global');
    }
}
