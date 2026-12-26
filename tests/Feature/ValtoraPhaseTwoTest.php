<?php

namespace Tests\Feature;

use App\Models\ApprovalItem;
use App\Models\FollowupSequence;
use App\Models\Lead;
use App\Models\PlatformSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CloserOrchestratorService;
use App\Services\FollowupEngineService;
use App\Services\LeadDiscoveryService;
use App\Services\WebhookProcessorService;
use Database\Seeders\ValtoraSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ValtoraPhaseTwoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ValtoraSeeder::class);
    }

    public function test_go_live_webhook_kit_is_clean_and_tailored_per_workspace(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $eventio = Tenant::where('slug', 'eventio')->firstOrFail();

        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $social->id]);
        $this->actingAs($admin)->get('/app/webhooks')
            ->assertOk()
            ->assertSee('Q4iGrowthWebhook')
            ->assertSee('Q4I_GROWTH_WEBHOOK_URL')
            ->assertSee('store.created')
            ->assertSee('order.paid')
            ->assertDontSee('services.valtora', false);

        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $eventio->id]);
        $this->actingAs($admin)->get('/app/webhooks')
            ->assertOk()
            ->assertSee('Q4iGrowthWebhook')
            ->assertSee('event.draft_created')
            ->assertSee('ticket.order_paid')
            ->assertDontSee('services.valtora', false);
    }

    public function test_google_places_discovery_and_deduplication(): void
    {
        PlatformSetting::current()->update([
            'google_places_api_key' => 'fake-places-key-123',
        ]);

        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();

        Http::fake([
            'places.googleapis.com/*' => Http::response([
                'places' => [
                    [
                        'id' => 'ChIJ_LAGOS_WIG_01',
                        'displayName' => ['text' => 'Ikeja Hair Palace'],
                        'formattedAddress' => '12 Allen Avenue, Ikeja, Lagos',
                        'internationalPhoneNumber' => '+234 803 555 0101',
                        'websiteUri' => 'https://ikejahair.ng',
                        'rating' => 4.8,
                        'userRatingCount' => 42,
                        'primaryTypeDisplayName' => ['text' => 'Hair Store'],
                    ],
                    [
                        'id' => 'ChIJ_LAGOS_WIG_02',
                        'displayName' => ['text' => 'Lekki Lace Lounge'],
                        'formattedAddress' => 'Admiralty Way, Lekki, Lagos',
                        'internationalPhoneNumber' => '08095550202',
                        'rating' => 4.6,
                        'userRatingCount' => 19,
                    ],
                ],
            ], 200),
        ]);

        $discovery = app(LeadDiscoveryService::class);
        $first = $discovery->discoverForTenant($social, 'wig vendor', 'Lagos', 5);

        $this->assertEquals('google_places', $first['engine']);
        $this->assertEquals(2, $first['created']);
        $this->assertEquals(0, $first['skipped_duplicates']);
        $this->assertDatabaseHas('leads', [
            'tenant_id' => $social->id,
            'place_id' => 'ChIJ_LAGOS_WIG_01',
            'phone' => '+2348035550101',
            'website_url' => 'https://ikejahair.ng',
        ]);

        // Second identical hunt must deduplicate both leads
        $second = $discovery->discoverForTenant($social, 'wig vendor', 'Lagos', 5);
        $this->assertEquals(0, $second['created']);
        $this->assertEquals(2, $second['skipped_duplicates']);
    }

    public function test_live_web_search_discovery_parses_json_and_deduplicates(): void
    {
        PlatformSetting::current()->update([
            'google_places_api_key' => null,
            'gemini_api_key' => 'fake-engine-key-456',
        ]);

        $eventio = Tenant::where('slug', 'eventio')->firstOrFail();

        $searchJson = json_encode([
            [
                'business_name' => 'Lagos Comedy Nights',
                'contact_name' => 'Femi Cole',
                'phone' => '08025550909',
                'email' => 'hello@lagoscomedy.ng',
                'social_handle' => '@lagoscomedynights',
                'website_url' => 'https://lagoscomedy.ng',
                'city' => 'Lagos',
                'signal_note' => 'Runs monthly live comedy shows in Victoria Island.',
                'source_url' => 'https://lagoscomedy.ng',
            ],
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                // Call 1: Live Web Search discovery
                ->push([
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [['type' => 'text', 'text' => "```json\n{$searchJson}\n```"]],
                        ],
                    ],
                ], 200)
                // Call 2: Scoring newly created lead
                ->push([
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [[
                                'type' => 'text',
                                'text' => json_encode([
                                    'grade' => 'A',
                                    'score' => 92,
                                    'reasoning' => 'High-volume recurring ticketed shows in Lagos.',
                                    'draft_pitch' => 'Hi Femi, stop fake alerts at your comedy show gates with Eventio QR tickets.',
                                    'wa_prefill_text' => 'Hi Eventio! Build a preview for Lagos Comedy Nights.',
                                ]),
                            ]],
                        ],
                    ],
                ], 200),
        ]);

        $res = app(LeadDiscoveryService::class)->discoverForTenant($eventio, 'comedy show promoter', 'Lagos', 3);

        $this->assertEquals('live_web_search', $res['engine']);
        $this->assertEquals(1, $res['created']);
        $this->assertDatabaseHas('leads', [
            'tenant_id' => $eventio->id,
            'business_name' => 'Lagos Comedy Nights',
            'phone' => '+2348025550909',
            'ai_grade' => 'A',
            'source' => 'live_web_search',
        ]);
    }

    public function test_followup_cadence_enrollment_approval_queue_and_auto_dispatch_wat_guardrail(): void
    {
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $social->update([
            'auto_followup_enabled' => true,
            'followup_mode' => 'approval_queue',
        ]);

        $lead = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Sola Ade',
            'business_name' => 'Sola Kicks',
            'phone' => '+2348037771122',
            'email' => 'sola@solakicks.ng',
            'source' => 'manual',
            'stage' => 'approval_pending',
            'autopilot_enabled' => true,
        ]);

        $engine = app(FollowupEngineService::class);
        $base = Carbon::create(2026, 12, 25, 10, 0, 0, 'Africa/Lagos')->utc();
        $created = $engine->enrollLead($social, $lead, $base);
        $this->assertEquals(3, $created);
        // Duplicate enrollment blocked while active
        $this->assertEquals(0, $engine->enrollLead($social, $lead, $base));

        // Process step 1 (+2h) in approval_queue mode
        $statsQueue = $engine->processDueFollowups($social, $base->copy()->addHours(3));
        $this->assertEquals(1, $statsQueue['queued']);
        $this->assertDatabaseHas('approval_items', [
            'tenant_id' => $social->id,
            'lead_id' => $lead->id,
            'type' => 'followup_step',
        ]);

        // Switch to auto_dispatch and run at 22:00 WAT:
        // Step 2 (SMS) MUST be deferred to next 08:05 WAT; Step 3 (Email) sends 24/7.
        $social->update(['followup_mode' => 'auto_dispatch']);
        $nightWat = Carbon::create(2026, 12, 28, 22, 0, 0, 'Africa/Lagos')->utc();
        $step2 = FollowupSequence::where('lead_id', $lead->id)->where('step_number', 2)->firstOrFail();
        $step3 = FollowupSequence::where('lead_id', $lead->id)->where('step_number', 3)->firstOrFail();
        $step2->update(['scheduled_at' => $nightWat->copy()->subMinutes(15)]);
        $step3->update(['scheduled_at' => $nightWat->copy()->subMinutes(10)]);

        $statsAuto = $engine->processDueFollowups($social, $nightWat);
        $this->assertEquals(1, $statsAuto['sent']);
        $this->assertEquals(1, $statsAuto['deferred_wat']);
        $this->assertEquals('sent', $step3->fresh()->status);
        $this->assertEquals('pending', $step2->fresh()->status);
        $this->assertEquals('08:05', $step2->fresh()->scheduled_at->timezone('Africa/Lagos')->format('H:i'));
    }

    public function test_inbound_reply_stop_optout_and_paid_webhook_cancel_followups(): void
    {
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $engine = app(FollowupEngineService::class);
        $orchestrator = app(CloserOrchestratorService::class);

        // 1) "STOP" opts lead out and cancels all steps
        $leadOpt = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Tope Stop',
            'phone' => '+2348051110001',
            'source' => 'manual',
            'stage' => 'conversing',
            'autopilot_enabled' => true,
        ]);
        $engine->enrollLead($social, $leadOpt);

        $res = $orchestrator->handleInbound(
            tenant: $social,
            channel: 'whatsapp',
            body: 'STOP',
            phone: $leadOpt->phone,
            name: $leadOpt->name,
            existingLead: $leadOpt,
            sendViaWhatsApp: false
        );

        $this->assertTrue($res['ai_skipped']);
        $this->assertEquals('lead_opted_out', $res['reason']);
        $this->assertTrue($leadOpt->fresh()->opted_out);
        $this->assertEquals(0, FollowupSequence::where('lead_id', $leadOpt->id)->where('status', 'pending')->count());

        // 2) Paid webhook cancels all pending steps
        $leadPaid = Lead::create([
            'tenant_id' => $social->id,
            'external_user_id' => 'ext_pay_cancel_1',
            'name' => 'Bisi Buyer',
            'phone' => '+2348051110002',
            'source' => 'webhook',
            'stage' => 'approval_pending',
            'autopilot_enabled' => true,
        ]);
        $engine->enrollLead($social, $leadPaid);

        app(WebhookProcessorService::class)->process($social, [
            'event_id' => 'evt_paid_cancel_1',
            'event_type' => 'order.paid',
            'occurred_at' => now()->toIso8601String(),
            'user' => ['external_id' => 'ext_pay_cancel_1', 'name' => 'Bisi Buyer', 'phone' => '+2348051110002'],
            'data' => ['order_id' => 'ORD-CANCEL-1', 'amount' => 50000, 'platform_fee' => 750],
        ], 'idem_cancel_1');

        $this->assertEquals(
            3,
            FollowupSequence::where('lead_id', $leadPaid->id)->where('status', 'cancelled')->where('cancel_reason', 'converted_paid')->count()
        );
    }

    public function test_commands_and_followups_ui_tab_work_cleanly(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $social->update(['auto_discovery_enabled' => true]);

        $this->artisan('q4i:discover-leads --tenant=social-commerce --limit=2')->assertExitCode(0);
        $this->artisan('q4i:run-followups --tenant=social-commerce')->assertExitCode(0);

        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $social->id]);
        $this->actingAs($admin)->get('/app/leads?tab=followups')
            ->assertOk()
            ->assertSee('Automated Follow-Up Cadence');

        $this->actingAs($admin)->get('/app/settings?scope=global')
            ->assertOk()
            ->assertSee('Google Places API Key');

        $this->actingAs($admin)->get('/app/settings?scope=workspace')
            ->assertOk()
            ->assertSee('Autonomous Discovery')
            ->assertSee('q4i:run-followups')
            ->assertSee('q4i:discover-leads');
    }

    public function test_regional_targeting_batch_12_and_smart_cold_routing(): void
    {
        PlatformSetting::current()->update([
            'google_places_api_key' => 'fake-places-key-region',
            'whatsapp_phone_number_id' => '1605724782624351',
            'whatsapp_access_token' => 'fake-wa-token',
        ]);

        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();

        $places = [];
        for ($i = 1; $i <= 12; $i++) {
            $places[] = [
                'id' => "ChIJ_ACCRA_{$i}",
                'displayName' => ['text' => "Accra Boutique {$i}"],
                'formattedAddress' => "Osu Street {$i}, Accra",
                'internationalPhoneNumber' => '+23324000' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'websiteUri' => "https://accraboutique{$i}.gh",
            ];
        }

        Http::fake([
            'places.googleapis.com/*' => function ($request) use ($places) {
                $this->assertEquals('wig vendor in Accra, Ghana', $request['textQuery']);
                $this->assertEquals(12, $request['maxResultCount']);

                return Http::response(['places' => $places], 200);
            },
        ]);

        $res = app(LeadDiscoveryService::class)->discoverForTenant($social, 'wig vendor', 'Accra, Ghana', 12);

        $this->assertEquals('google_places', $res['engine']);
        $this->assertEquals(12, $res['created']);
        $this->assertEquals(0, ApprovalItem::where('tenant_id', $social->id)->where('title', 'like', '%Accra Boutique%')->where('channel', 'whatsapp')->count());
        $this->assertEquals(12, ApprovalItem::where('tenant_id', $social->id)->where('title', 'like', '%Accra Boutique%')->where('channel', 'sms')->count());
    }

    public function test_smart_channel_routes_whatsapp_only_with_open_24h_window_and_reroutes_cold_followups(): void
    {
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $social->update(['followup_mode' => 'auto_dispatch']);

        // Cold lead with NO WhatsApp window -> enrolled on email/sms, NOT whatsapp
        $cold = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Cold Lead',
            'phone' => '+2348039990001',
            'email' => 'cold@example.ng',
            'source' => 'manual',
            'stage' => 'approval_pending',
            'autopilot_enabled' => true,
        ]);

        $engine = app(FollowupEngineService::class);
        $engine->enrollLead($social, $cold);
        $this->assertEquals(0, FollowupSequence::where('lead_id', $cold->id)->where('channel', 'whatsapp')->count());

        // Force a cold WhatsApp step to verify auto_dispatch reroutes to SMS at daytime WAT
        $seq = FollowupSequence::where('lead_id', $cold->id)->where('step_number', 1)->firstOrFail();
        $dayWat = Carbon::create(2026, 12, 25, 11, 0, 0, 'Africa/Lagos')->utc();
        $seq->update(['channel' => 'whatsapp', 'scheduled_at' => $dayWat->copy()->subMinutes(5)]);

        $stats = $engine->processDueFollowups($social, $dayWat);
        $this->assertEquals(1, $stats['sent']);
        $this->assertEquals('sms', $seq->fresh()->channel);

        // Warm lead WITH open 24h WhatsApp window -> Step 1 routes directly to WhatsApp
        $warm = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Warm Lead',
            'phone' => '+2348039990002',
            'email' => 'warm@example.ng',
            'source' => 'whatsapp_inbound',
            'stage' => 'conversing',
            'autopilot_enabled' => true,
        ]);
        $warm->conversations()->create([
            'tenant_id' => $social->id,
            'channel' => 'whatsapp',
            'status' => 'ai_active',
            'window_expires_at' => now()->addHours(18),
        ]);

        $engine->enrollLead($social, $warm);
        $this->assertEquals('whatsapp', FollowupSequence::where('lead_id', $warm->id)->where('step_number', 1)->firstOrFail()->channel);
    }

    public function test_bulk_approve_all_pending_and_workspace_batch_size_settings(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();

        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $social->id]);

        // Save batch size 15 + auto_dispatch_discovery
        $this->actingAs($admin)->post('/app/settings', [
            'name' => 'Q4I Social Commerce',
            'product_url' => 'https://pay.q4iltd.com/social-commerce',
            'status' => 'live',
            'currency' => 'NGN',
            'daily_outbound_cap' => 50,
            'ai_model_fast' => 'gemini-3.6-flash',
            'ai_model_reasoning' => 'gemini-3.6-flash',
            'discovery_batch_size' => 15,
            'auto_dispatch_discovery' => '1',
            'auto_discovery_enabled' => '1',
            'auto_followup_enabled' => '1',
            'followup_mode' => 'approval_queue',
            'discovery_cities_csv' => 'Lagos, Nigeria, Accra, Ghana',
        ])->assertRedirect();

        $this->assertEquals(15, $social->fresh()->effectiveDiscoveryBatchSize());
        $this->assertTrue($social->fresh()->auto_dispatch_discovery);

        // Bulk approve all pending items (3 seeded pending items)
        $pendingCount = ApprovalItem::where('tenant_id', $social->id)->where('status', 'pending')->count();
        $this->assertGreaterThan(0, $pendingCount);

        $this->actingAs($admin)->post('/app/approvals/approve-all')->assertRedirect();
        $this->assertEquals(0, ApprovalItem::where('tenant_id', $social->id)->where('status', 'pending')->count());

        // Discovery command honors workspace batch size 15 (and auto-dispatches SMS)
        $this->artisan('q4i:discover-leads --tenant=social-commerce')->assertExitCode(0);
        $this->assertEquals(15, Lead::where('tenant_id', $social->id)->where('source', 'sandbox_signal')->count());
    }

    public function test_google_places_batch_uses_single_ai_scoring_call(): void
    {
        PlatformSetting::current()->update([
            'google_places_api_key' => 'fake-places-batch',
            'gemini_api_key' => 'fake-engine-batch',
        ]);

        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();

        $places = [];
        for ($i = 1; $i <= 10; $i++) {
            $places[] = [
                'id' => "ChIJ_BATCH_{$i}",
                'displayName' => ['text' => "Batch Vendor {$i}"],
                'formattedAddress' => "Victoria Island {$i}, Lagos",
                'internationalPhoneNumber' => '+234803100' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
            ];
        }

        $aiCalls = 0;

        Http::fake([
            'places.googleapis.com/*' => Http::response(['places' => $places], 200),
            'generativelanguage.googleapis.com/*' => function ($request) use (&$aiCalls) {
                $aiCalls++;
                $inputArr = [];
                $raw = (string) ($request['input'] ?? '');
                if (preg_match('/\[[\s\S]*\]/', $raw, $m)) {
                    $inputArr = json_decode($m[0], true) ?: [];
                }

                $scored = array_map(fn ($row) => [
                    'lead_id' => $row['lead_id'],
                    'grade' => 'A',
                    'score' => 88,
                    'reasoning' => 'Great fit for Q4I.',
                    'draft_pitch' => "Hi {$row['business_name']}, launch free on Q4I Social Commerce today!",
                    'wa_prefill_text' => "Hi Q4I! Preview for {$row['business_name']}.",
                ], $inputArr);

                return Http::response([
                    'steps' => [[
                        'type' => 'model_output',
                        'content' => [['type' => 'text', 'text' => json_encode(['results' => $scored])]],
                    ]],
                ], 200);
            },
        ]);

        $res = app(LeadDiscoveryService::class)->discoverForTenant($social, 'wig vendor', 'Lagos, Nigeria', 10);

        $this->assertEquals('google_places', $res['engine']);
        $this->assertEquals(10, $res['created']);
        $this->assertEquals(1, $aiCalls, 'Expected 1 batched AI scoring call for 10 leads.');
        $this->assertEquals(10, Lead::where('tenant_id', $social->id)->where('ai_grade', 'A')->where('source', 'google_places')->count());
    }

    public function test_live_web_search_with_inline_pitch_uses_single_call_only(): void
    {
        PlatformSetting::current()->update([
            'google_places_api_key' => null,
            'gemini_api_key' => 'fake-engine-inline',
        ]);

        $eventio = Tenant::where('slug', 'eventio')->firstOrFail();
        $aiCalls = 0;

        $json = json_encode([
            [
                'business_name' => 'Lagos Jazz Festival',
                'contact_name' => 'Tunde Ade',
                'phone' => '+2348025551199',
                'email' => 'hello@lagosjazz.ng',
                'social_handle' => '@lagosjazzfest',
                'website_url' => 'https://lagosjazz.ng',
                'city' => 'Lagos, Nigeria',
                'signal_note' => 'Annual ticketed concert series.',
                'grade' => 'A',
                'score' => 94,
                'reasoning' => 'High ticket volume and repeat audience.',
                'draft_pitch' => 'Hi Tunde, sell QR tickets for Lagos Jazz Festival with zero fake alerts via Eventio.',
                'wa_prefill_text' => 'Hi Eventio! Build a preview for Lagos Jazz Festival.',
            ],
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => function () use (&$aiCalls, $json) {
                $aiCalls++;

                return Http::response([
                    'steps' => [[
                        'type' => 'model_output',
                        'content' => [['type' => 'text', 'text' => $json]],
                    ]],
                ], 200);
            },
        ]);

        $res = app(LeadDiscoveryService::class)->discoverForTenant($eventio, 'concert organizer', 'Lagos, Nigeria', 5);

        $this->assertEquals('live_web_search', $res['engine']);
        $this->assertEquals(1, $res['created']);
        $this->assertEquals(1, $aiCalls, 'Expected exactly 1 single-shot AI call when inline pitch is returned.');
        $this->assertDatabaseHas('leads', [
            'tenant_id' => $eventio->id,
            'business_name' => 'Lagos Jazz Festival',
            'ai_grade' => 'A',
            'ai_score' => 94,
        ]);
    }

    public function test_live_search_timeout_does_not_create_fake_sandbox_leads(): void
    {
        PlatformSetting::current()->update([
            'google_places_api_key' => null,
            'gemini_api_key' => 'fake-engine-timeout',
        ]);

        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response('Gateway Timeout', 504),
        ]);

        $res = app(LeadDiscoveryService::class)->discoverForTenant($social, 'wig vendor', 'Lagos, Nigeria', 10);

        $this->assertEquals(0, $res['created']);
        $this->assertArrayHasKey('warning', $res);
        $this->assertEquals(0, Lead::where('tenant_id', $social->id)->where('source', 'sandbox_signal')->count());
    }

    public function test_sms_formatter_enforces_single_gsm7_page_with_url_and_no_bloat(): void
    {
        $sender = app(\App\Services\Q4iSenderService::class);
        $bloated = "Hi E. Gadgets phone store, love what you’re doing with E. Gadgets phone store! Instead of chasing 'DM for price' & risky pay-on-delivery orders, Q4I Social Commerce gives you a free WhatsApp checkout store (₦0/mo, 1.5% escrow only on completed sales, ₦50 payout) — zero monthly fees! WhatsApp Handoff: https://wa.me/2348126461784?text=Hi%20Q4I%21%20I%20want%20to%20preview%20a%20free%20Social%20Commerce%20store%20for%20E.%20Gadgets%20phone%20store.";

        $out = $sender->formatSinglePageSms($bloated, 'https://wa.me/2348126461784', 155);

        $this->assertLessThanOrEqual(155, strlen($out), "SMS exceeded 1 page: {$out}");
        $this->assertSame(1, preg_match('/^[\x20-\x7E]+$/', $out), "SMS contains non-GSM7 Unicode: {$out}");
        $this->assertStringContainsString('https://wa.me/2348126461784', $out);
        $this->assertStringNotContainsString('?text=', $out);
        $this->assertStringNotContainsString('₦', $out);
        $this->assertStringNotContainsString('WhatsApp Handoff', $out);
    }

    public function test_send_sms_dispatches_single_page_ascii_with_url_to_africastalking(): void
    {
        \App\Models\PlatformSetting::current()->update([
            'at_username' => 'q4gl-ml',
            'at_api_key' => 'test-at-key',
            'at_sender_promotional' => 'QFOURIPROMO',
            'whatsapp_display_number' => '+2348126461784',
        ]);

        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $sentMessage = null;

        Http::fake([
            'api.africastalking.com/*' => function ($request) use (&$sentMessage) {
                $sentMessage = (string) ($request['message'] ?? '');

                return Http::response([
                    'SMSMessageData' => [
                        'Recipients' => [['status' => 'Success', 'messageId' => 'ATXid_1', 'cost' => 'NGN 4.0000']],
                    ],
                ], 200);
            },
        ]);

        $dayWat = Carbon::create(2026, 12, 26, 11, 0, 0, 'Africa/Lagos')->utc();
        $longMsg = "Hi Vendor! Q4I Social Commerce gives you ₦0/mo escrow vault — zero fake alerts, 1.5% fee, ₦50 payout, Shipbubble auto-dispatch! WhatsApp Handoff: https://wa.me/2348126461784?text=Hello%20world%20from%20Nigeria%20very%20long%20link%20text";
        $res = app(\App\Services\Q4iSenderService::class)->sendSms($social, '+2348031234567', $longMsg, 'promotional', $dayWat);

        $this->assertTrue($res['ok']);
        $this->assertNotNull($sentMessage);
        $this->assertLessThanOrEqual(155, strlen($sentMessage));
        $this->assertSame(1, preg_match('/^[\x20-\x7E]+$/', $sentMessage));
        $this->assertStringContainsString('https://wa.me/2348126461784', $sentMessage);
    }

    public function test_channel_copy_sms_is_one_page_email_is_detailed_and_no_duplicate_name(): void
    {
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $lead = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'E. Gadgets phone store',
            'business_name' => 'E. Gadgets phone store',
            'phone' => '+2349072589858',
            'email' => 'sales@egadgets.ng',
            'source' => 'google_places',
            'stage' => 'discovered',
        ]);

        $gemini = app(\App\Services\GeminiAgentService::class);
        $scored = $gemini->scoreAndDraftLead($social, $lead);
        $this->assertLessThanOrEqual(1, substr_count(strtolower($scored['draft_pitch']), 'e. gadgets'));
        $this->assertSame(1, preg_match('/^[\x20-\x7E]+$/', $scored['draft_pitch']));

        $smsFollowup = $gemini->generateFollowupDraft($social, $lead, 1, 'sms');
        $this->assertLessThanOrEqual(155, strlen($smsFollowup));
        $this->assertSame(1, preg_match('/^[\x20-\x7E]+$/', $smsFollowup));
        $this->assertStringContainsString('https://', $smsFollowup);

        $emailFollowup = $gemini->generateFollowupDraft($social, $lead, 1, 'email');
        $this->assertGreaterThan(220, strlen($emailFollowup));
        $this->assertStringContainsString('https://pay.q4iltd.com/vendor/register', $emailFollowup);

        $initialEmail = $gemini->generateEmailOutreachBody($social, $lead);
        $this->assertGreaterThan(300, strlen($initialEmail));
        $this->assertStringContainsString('1.5% escrow', $initialEmail);
    }
}
