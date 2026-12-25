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

        // Switch to auto_dispatch and run step 3 (SMS) at 22:00 WAT -> held for next 08:05 WAT!
        $social->update(['followup_mode' => 'auto_dispatch']);
        $nightWat = Carbon::create(2026, 12, 28, 22, 0, 0, 'Africa/Lagos')->utc();
        $step3 = FollowupSequence::where('lead_id', $lead->id)->where('step_number', 3)->firstOrFail();
        $step3->update(['scheduled_at' => $nightWat->copy()->subMinutes(10)]);
        // Advance step 2 so we test step 2 sent + step 3 deferred
        $statsAuto = $engine->processDueFollowups($social, $nightWat);
        $this->assertEquals(1, $statsAuto['sent']);
        $this->assertEquals(1, $statsAuto['deferred_wat']);
        $this->assertEquals('pending', $step3->fresh()->status);
        $this->assertEquals('08:05', $step3->fresh()->scheduled_at->timezone('Africa/Lagos')->format('H:i'));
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
}
