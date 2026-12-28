<?php

namespace Database\Seeders;

use App\Models\AgentActivity;
use App\Models\ApprovalItem;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\PlatformSetting;
use App\Models\RevenueAttribution;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ValtoraSeeder extends Seeder
{
    public function run(): void
    {
        PlatformSetting::current();

        $admin = User::updateOrCreate(
            ['email' => 'admin@q4iltd.com'],
            [
                'name' => 'Q4I Growth Admin',
                'password' => Hash::make('Valtora@2026'),
                'email_verified_at' => now(),
            ]
        );

        // Tenant 1: Q4I Social Commerce (LIVE pilot beachhead)
        $social = Tenant::updateOrCreate(
            ['slug' => 'social-commerce'],
            [
                'name' => 'Q4I Social Commerce',
                'product_url' => 'https://pay.q4iltd.com/social-commerce',
                'status' => 'live',
                'currency' => 'NGN',
                'external_crm_id' => 'q4i_internal_sc_01',
                'monthly_price_ngn' => 0,
                'webhook_secret' => 'whsec_sc_' . Str::random(32),
                'whatsapp_phone_number_id' => null,
                'whatsapp_waba_id' => null,
                'whatsapp_display_number' => '+2349045936806',
                'whatsapp_verify_token' => 'q4i_verify_sc_2026',
                'sender_api_url' => null,
                'sender_id' => null,
                'at_username' => null,
                'daily_outbound_cap' => 40,
                'ai_model_fast' => 'gemini-3.6-flash',
                'ai_model_reasoning' => 'gemini-3.6-flash',
                'product_brain' => [
                    'positioning' => 'Sell on WhatsApp & Instagram. Get Paid Safely with Q4I Escrow Vault + automated local & worldwide delivery + 4-digit delivery PIN.',
                    'pricing' => '₦0 Monthly Fee · 1.5% Escrow Fee (completed orders only) · ₦50 Flat Payout to any Nigerian bank · 24h auto-release.',
                    'offer_hook' => 'Send 2 product photos + prices on WhatsApp — we build your live checkout storefront in 60 seconds.',
                    'icp' => 'Nigerian Instagram, TikTok, and WhatsApp SME vendors (fashion, hair/wigs, skincare, sneakers, gadgets, cakes/food) losing sales to "DM for price" friction, fake alerts, and pay-on-delivery cancellations.',
                    'tone' => 'Warm, punchy, Lagos-smart business English. Keep WhatsApp messages under 75 words. Match light Pidgin if the vendor uses it.',
                    'onboarding_url' => 'https://pay.q4iltd.com/vendor/register',
                    'action_api_url' => 'https://pay.q4iltd.com/api/agent',
                    'payout_terms' => 'Backed by CBN-regulated settlement partners (RexPay / 9PSB). Funds release automatically 24h after buyer confirms 4-digit PIN.',
                    'objections' => [
                        'fake_alerts' => 'Buyers pay into the locked Q4I Escrow Vault upfront — zero bank transfer screenshot scams.',
                        'pod_distrust' => 'No more wasted dispatch fees from rejected pay-on-delivery orders. Local & international couriers dispatch only after funds are locked in escrow.',
                        'worldwide_shipping' => 'Ship seamlessly across Nigeria and internationally to buyers in the UK, US, Europe, and worldwide — all backed by Q4I Escrow Vault.',
                        'bvn_kyc' => 'BVN is strictly used to match your payout bank account name under CBN/9PSB rules so your vault stays protected.',
                        'cost' => 'Zero monthly subscription. You pay ₦0 unless you complete a sale (1.5% escrow + ₦50 flat payout).',
                    ],
                ],
            ]
        );

        // Tenant 2: Eventio (SANDBOX while audit fixes roll out)
        $eventio = Tenant::updateOrCreate(
            ['slug' => 'eventio'],
            [
                'name' => 'Eventio',
                'product_url' => 'https://eventio.website',
                'status' => 'sandbox',
                'currency' => 'NGN',
                'external_crm_id' => 'q4i_internal_ev_02',
                'monthly_price_ngn' => 0,
                'webhook_secret' => 'whsec_ev_' . Str::random(32),
                'whatsapp_phone_number_id' => null,
                'whatsapp_waba_id' => null,
                'whatsapp_display_number' => '+2349040225843',
                'whatsapp_verify_token' => 'q4i_verify_ev_2026',
                'sender_api_url' => null,
                'sender_id' => null,
                'at_username' => null,
                'daily_outbound_cap' => 30,
                'ai_model_fast' => 'gemini-3.6-flash',
                'ai_model_reasoning' => 'gemini-3.6-flash',
                'product_brain' => [
                    'positioning' => 'Modern QR ticketing, RexPay instant checkout, live streaming & Promoter Hub for Nigerian concerts, conferences, campus shows & private parties.',
                    'pricing' => 'Free to list events. Competitive per-ticket fee on paid tickets only (passable to attendees) with bank transfer, card & USSD via RexPay.',
                    'offer_hook' => 'Send your event flyer on WhatsApp — we spin up a live QR ticket preview page in 2 minutes.',
                    'icp' => 'Nigerian event organizers, club promoters, campus associations, churches, conference hosts & wedding planners using manual bank transfers + WhatsApp screenshots.',
                    'tone' => 'Energetic, practical, organizer-first. Highlight zero fake transfer screenshots at the gate.',
                    'onboarding_url' => 'https://eventio.website/register',
                    'action_api_url' => 'https://eventio.website/api/agent',
                    'payout_terms' => 'Verified RexPay transaction settlement straight to Nigerian bank accounts.',
                    'objections' => [
                        'fake_screenshots' => 'Every ticket gets a unique signed QR code issued only after RexPay clears the payment.',
                        'buyer_friction' => 'Supports bank transfer, card & USSD with instant mobile QR delivery.',
                        'setup_speed' => 'Upload your flyer and ticket tiers — publish in under 2 minutes.',
                    ],
                ],
            ]
        );

        // Seed Social Commerce Leads
        $scLeadsData = [
            [
                'external_user_id' => 'sc_m_101',
                'name' => 'Zainab Adeyemi',
                'business_name' => 'Zara Glow Beauty',
                'phone' => '+2348035550141',
                'email' => 'zainab@zaraglow.ng',
                'social_handle' => '@zaraglowbeauty',
                'city' => 'Lagos',
                'source' => 'instagram_signal',
                'stage' => 'paid',
                'ai_grade' => 'A',
                'ai_score' => 94,
                'ai_reasoning' => 'High-volume IG skincare seller with "DM to order" in bio and Lekki same-day dispatch complaints.',
                'draft_pitch' => 'Hi Zainab, love Zara Glow! Swap "DM for price" for a free WhatsApp checkout store (₦0/mo, 1.5% escrow).',
                'attribution_ref' => 'ig_lagos_skincare_dec',
                'attributed_revenue' => 485000,
                'last_contacted_at' => now()->subHours(2),
            ],
            [
                'external_user_id' => 'sc_m_102',
                'name' => 'Chidinma Okafor',
                'business_name' => 'ML Kicks Lagos',
                'phone' => '+2348095550288',
                'email' => 'hello@mlkicks.ng',
                'social_handle' => '@mlkickslagos',
                'city' => 'Lagos',
                'source' => 'whatsapp_inbound',
                'stage' => 'conversing',
                'ai_grade' => 'A',
                'ai_score' => 91,
                'ai_reasoning' => 'Sneaker vendor losing 3–4 pay-on-delivery orders weekly across Surulere and Ajah.',
                'draft_pitch' => 'Lock buyer payment in Escrow Vault before your dispatch rider moves — zero rejected POD.',
                'attribution_ref' => 'wa_inbound',
                'attributed_revenue' => 142000,
                'last_contacted_at' => now()->subMinutes(18),
            ],
            [
                'external_user_id' => 'sc_m_103',
                'name' => 'Sadiq Bello',
                'business_name' => 'Abuja Luxe Gadgets',
                'phone' => '+2348055550390',
                'email' => 'sadiq@abujaluxe.ng',
                'social_handle' => '@abujaluxegadgets',
                'city' => 'Abuja',
                'source' => 'tiktok_signal',
                'stage' => 'escalated',
                'ai_grade' => 'A',
                'ai_score' => 89,
                'ai_reasoning' => 'High-ticket phone/laptop seller requesting bulk inventory import & corporate settlement review.',
                'draft_pitch' => 'High-ticket escrow protection with CBN/9PSB backed vault + 4-digit PIN handover.',
                'attribution_ref' => 'tt_abuja_gadgets_dec',
                'escalated_to_human' => true,
                'attributed_revenue' => 0,
                'last_contacted_at' => now()->subMinutes(42),
            ],
            [
                'external_user_id' => 'sc_m_104',
                'name' => 'Toluwani Balogun',
                'business_name' => 'Lush Hair Vault',
                'phone' => '+2348125550411',
                'email' => 'tolu@lushhair.ng',
                'social_handle' => '@lushhairvault',
                'city' => 'Port Harcourt',
                'source' => 'instagram_signal',
                'stage' => 'approval_pending',
                'ai_grade' => 'A',
                'ai_score' => 87,
                'ai_reasoning' => 'Created empty storefront 3 hours ago; zero products uploaded yet.',
                'draft_pitch' => 'Hi Toluwani! Drop 2 wig photos + prices right here and we will stock your store for you.',
                'attribution_ref' => 'ig_ph_hair_dec',
                'attributed_revenue' => 0,
                'last_contacted_at' => now()->subHours(3),
            ],
            [
                'external_user_id' => 'sc_m_105',
                'name' => 'Blessing Nwosu',
                'business_name' => 'BeeCakes & Treats',
                'phone' => '+2347035550522',
                'email' => 'blessing@beecakes.ng',
                'social_handle' => '@beecakes_ibadan',
                'city' => 'Ibadan',
                'source' => 'instagram_signal',
                'stage' => 'scored',
                'ai_grade' => 'B',
                'ai_score' => 76,
                'ai_reasoning' => 'Active food/cake vendor taking manual bank transfers in WhatsApp status comments.',
                'draft_pitch' => 'Hi Blessing, turn your WhatsApp Status cake drops into instant paid orders (₦0/mo, ₦50 payout).',
                'attribution_ref' => 'ig_ibadan_food_dec',
                'attributed_revenue' => 0,
                'last_contacted_at' => null,
            ],
            [
                'external_user_id' => null,
                'name' => 'Kemi Daramola',
                'business_name' => 'Kemi Thrift Finds',
                'phone' => '+2348165550699',
                'email' => null,
                'social_handle' => '@kemithriftfinds',
                'city' => 'Lagos',
                'source' => 'csv_import',
                'stage' => 'discovered',
                'ai_grade' => null,
                'ai_score' => 0,
                'ai_reasoning' => null,
                'draft_pitch' => null,
                'attribution_ref' => 'csv_yaba_thrift',
                'attributed_revenue' => 0,
                'last_contacted_at' => null,
            ],
        ];

        $scLeads = [];
        foreach ($scLeadsData as $item) {
            $prefill = 'Hi Q4I! I want to preview a free Social Commerce store for ' . $item['business_name'] . '.';
            $item['wa_handoff_url'] = 'https://wa.me/2349045936806?text=' . rawurlencode($prefill);
            $scLeads[$item['email'] ?? $item['name']] = Lead::updateOrCreate(
                ['tenant_id' => $social->id, 'phone' => $item['phone']],
                array_merge($item, ['tenant_id' => $social->id])
            );
        }

        // Conversations for Social Commerce
        $mlKicks = $scLeads['hello@mlkicks.ng'];
        $conv1 = Conversation::firstOrCreate(
            ['tenant_id' => $social->id, 'lead_id' => $mlKicks->id, 'channel' => 'whatsapp'],
            [
                'status' => 'ai_active',
                'external_thread_id' => $mlKicks->phone,
                'last_message_at' => now()->subMinutes(18),
                'window_expires_at' => now()->addHours(23),
            ]
        );
        if ($conv1->messages()->count() === 0) {
            Message::create([
                'conversation_id' => $conv1->id,
                'tenant_id' => $social->id,
                'direction' => 'inbound',
                'sender_type' => 'lead',
                'body' => 'Saw your ad. How do I stop buyers from sending fake transfer alerts when my rider gets to Ajah?',
                'delivery_status' => 'received',
                'created_at' => now()->subMinutes(22),
            ]);
            Message::create([
                'conversation_id' => $conv1->id,
                'tenant_id' => $social->id,
                'direction' => 'outbound',
                'sender_type' => 'ai_agent',
                'body' => "Zero fake alerts, Chidinma! Buyers pay into the **Q4I Escrow Vault** upfront (CBN-regulated partners RexPay/9PSB). Funds stay locked until delivery is confirmed (locally or worldwide) and the buyer shares their **4-digit PIN** — then money releases to you in 24h (₦50 flat payout). Ready to test your free store?",
                'ai_metadata' => ['model' => 'gemini-3.6-flash', 'sandbox_mode' => true, 'intent' => 'objection_handling', 'detected_objection' => 'trust_and_fake_alerts'],
                'delivery_status' => 'delivered',
                'created_at' => now()->subMinutes(21),
            ]);
            Message::create([
                'conversation_id' => $conv1->id,
                'tenant_id' => $social->id,
                'direction' => 'inbound',
                'sender_type' => 'lead',
                'body' => 'Omo that actually makes sense. Is there a monthly fee?',
                'delivery_status' => 'received',
                'created_at' => now()->subMinutes(19),
            ]);
            Message::create([
                'conversation_id' => $conv1->id,
                'tenant_id' => $social->id,
                'direction' => 'outbound',
                'sender_type' => 'ai_agent',
                'body' => "No monthly fee at all — **₦0/mo**! We only charge **1.5% Escrow Fee** when an order actually completes, plus **₦50 flat payout** to any Nigerian bank. Drop 2 sneaker photos + prices here or start free: https://pay.q4iltd.com/vendor/register",
                'ai_metadata' => ['model' => 'gemini-3.6-flash', 'sandbox_mode' => true, 'intent' => 'pricing_inquiry', 'detected_objection' => 'none'],
                'delivery_status' => 'delivered',
                'created_at' => now()->subMinutes(18),
            ]);
        }

        $sadiq = $scLeads['sadiq@abujaluxe.ng'];
        $conv2 = Conversation::firstOrCreate(
            ['tenant_id' => $social->id, 'lead_id' => $sadiq->id, 'channel' => 'whatsapp'],
            [
                'status' => 'escalated',
                'external_thread_id' => $sadiq->phone,
                'last_message_at' => now()->subMinutes(42),
                'window_expires_at' => now()->addHours(22),
            ]
        );
        if ($conv2->messages()->count() === 0) {
            Message::create([
                'conversation_id' => $conv2->id,
                'tenant_id' => $social->id,
                'direction' => 'inbound',
                'sender_type' => 'lead',
                'body' => 'We move ₦12m+ of iPhones monthly in Wuse 2. Can I speak to a human rep about bulk CSV upload and custom settlement?',
                'delivery_status' => 'received',
                'created_at' => now()->subMinutes(44),
            ]);
            Message::create([
                'conversation_id' => $conv2->id,
                'tenant_id' => $social->id,
                'direction' => 'outbound',
                'sender_type' => 'ai_agent',
                'body' => "Looping in our Q4I Lagos growth lead right now, Sadiq — they'll take over this WhatsApp thread shortly to walk you through bulk inventory onboarding and high-volume settlement options!",
                'ai_metadata' => ['model' => 'gemini-3.6-flash', 'sandbox_mode' => true, 'intent' => 'escalation_requested', 'should_escalate' => true],
                'delivery_status' => 'delivered',
                'created_at' => now()->subMinutes(42),
            ]);
        }

        // Approvals for Social Commerce
        if ($social->approvalItems()->count() === 0) {
            ApprovalItem::create([
                'tenant_id' => $social->id,
                'lead_id' => $scLeads['tolu@lushhair.ng']->id,
                'type' => 'recovery_nudge',
                'channel' => 'whatsapp',
                'title' => 'Empty Store Recovery: Lush Hair Vault',
                'draft_content' => "Hi Toluwani! Saw you opened your Q4I Social Commerce storefront — love the brand name. Reply here with 2 wig photos + prices and we'll help load your first products so buyers can check out with Escrow Vault today!",
                'status' => 'pending',
            ]);
            ApprovalItem::create([
                'tenant_id' => $social->id,
                'lead_id' => $scLeads['blessing@beecakes.ng']->id,
                'type' => 'outbound_pitch',
                'channel' => 'instagram_dm',
                'title' => 'IG Signal Pitch: BeeCakes & Treats (Ibadan)',
                'draft_content' => "Hi Blessing! Love your weekend tray cakes in Ibadan. Stop manually sending account numbers in DMs — Q4I Social Commerce gives you a free WhatsApp checkout store (₦0/mo, ₦50 payout). Tap to preview: {$scLeads['blessing@beecakes.ng']->wa_handoff_url}",
                'status' => 'pending',
            ]);
            ApprovalItem::create([
                'tenant_id' => $social->id,
                'lead_id' => $scLeads['zainab@zaraglow.ng']->id,
                'type' => 'cross_sell',
                'channel' => 'whatsapp',
                'title' => 'Q4I CRM Cross-Sell: Zara Glow Beauty (₦485,000 GMV)',
                'draft_content' => "Huge congrats Zainab on crossing ₦485,000 in Escrow-protected sales! Ready to auto-retarget your past buyers for refills with Q4I CRM + your own custom domain on host.q4iltd.com?",
                'status' => 'pending',
            ]);
        }

        // Revenue & Webhook Events for Social Commerce
        if ($social->webhookEvents()->count() === 0) {
            $we1 = WebhookEvent::create([
                'tenant_id' => $social->id,
                'idempotency_key' => 'seed_sc_evt_01',
                'event_type' => 'order.paid',
                'attribution_ref' => 'ig_lagos_skincare_dec',
                'payload' => ['event_type' => 'order.paid', 'data' => ['order_id' => 'ORD-90412', 'amount' => 265000]],
                'status' => 'processed',
                'action_taken' => 'Attributed NGN 265,000 revenue to lead.',
                'processed_at' => now()->subDays(2),
            ]);
            $we2 = WebhookEvent::create([
                'tenant_id' => $social->id,
                'idempotency_key' => 'seed_sc_evt_02',
                'event_type' => 'order.paid',
                'attribution_ref' => 'ig_lagos_skincare_dec',
                'payload' => ['event_type' => 'order.paid', 'data' => ['order_id' => 'ORD-90488', 'amount' => 220000]],
                'status' => 'processed',
                'action_taken' => 'Attributed NGN 220,000 revenue & queued Q4I CRM cross-sell.',
                'processed_at' => now()->subDay(),
            ]);
            $we3 = WebhookEvent::create([
                'tenant_id' => $social->id,
                'idempotency_key' => 'seed_sc_evt_03',
                'event_type' => 'order.paid',
                'attribution_ref' => 'wa_inbound',
                'payload' => ['event_type' => 'order.paid', 'data' => ['order_id' => 'ORD-90519', 'amount' => 142000]],
                'status' => 'processed',
                'action_taken' => 'Attributed NGN 142,000 revenue to lead.',
                'processed_at' => now()->subHours(5),
            ]);

            RevenueAttribution::create([
                'tenant_id' => $social->id,
                'lead_id' => $scLeads['zainab@zaraglow.ng']->id,
                'webhook_event_id' => $we1->id,
                'external_order_id' => 'ORD-90412',
                'amount' => 265000,
                'platform_fee' => 3975,
                'currency' => 'NGN',
                'campaign_ref' => 'ig_lagos_skincare_dec',
                'occurred_at' => now()->subDays(4),
            ]);
            RevenueAttribution::create([
                'tenant_id' => $social->id,
                'lead_id' => $scLeads['zainab@zaraglow.ng']->id,
                'webhook_event_id' => $we2->id,
                'external_order_id' => 'ORD-90488',
                'amount' => 220000,
                'platform_fee' => 3300,
                'currency' => 'NGN',
                'campaign_ref' => 'ig_lagos_skincare_dec',
                'occurred_at' => now()->subDays(2),
            ]);
            RevenueAttribution::create([
                'tenant_id' => $social->id,
                'lead_id' => $mlKicks->id,
                'webhook_event_id' => $we3->id,
                'external_order_id' => 'ORD-90519',
                'amount' => 142000,
                'platform_fee' => 2130,
                'currency' => 'NGN',
                'campaign_ref' => 'wa_inbound',
                'occurred_at' => now()->subHours(5),
            ]);
        }

        // Seed Eventio Leads
        $evLeadsData = [
            [
                'external_user_id' => 'ev_o_201',
                'name' => 'Dapo Ogunleye',
                'business_name' => 'Westend Fiesta Lagos',
                'phone' => '+2348025550901',
                'email' => 'dapo@westendfiesta.ng',
                'social_handle' => '@westendfiesta',
                'city' => 'Lagos',
                'source' => 'instagram_signal',
                'stage' => 'paid',
                'ai_grade' => 'A',
                'ai_score' => 95,
                'ai_reasoning' => 'Active ₦20,000/ticket nightlife event organizer needing clean QR gate scanning.',
                'draft_pitch' => 'Replace manual gate lists with signed QR tickets & RexPay verification.',
                'attribution_ref' => 'ev_lagos_fest_dec',
                'attributed_revenue' => 340000,
                'last_contacted_at' => now()->subHours(6),
            ],
            [
                'external_user_id' => 'ev_o_202',
                'name' => 'Amaka Eze',
                'business_name' => 'Abuja Founders Summit',
                'phone' => '+2348035550812',
                'email' => 'amaka@abujafounders.org',
                'social_handle' => '@abujafounders',
                'city' => 'Abuja',
                'source' => 'x_signal',
                'stage' => 'conversing',
                'ai_grade' => 'A',
                'ai_score' => 88,
                'ai_reasoning' => '350-seat tech conference currently using Google Forms + manual GTBank transfer checks.',
                'draft_pitch' => 'Move off Google Forms — Eventio automates attendee QR codes & RexPay receipts.',
                'attribution_ref' => 'ev_x_conferences',
                'attributed_revenue' => 0,
                'last_contacted_at' => now()->subHours(1),
            ],
            [
                'external_user_id' => null,
                'name' => 'Femi Ajayi',
                'business_name' => 'UNILAG Freshers Concert',
                'phone' => '+2348185550723',
                'email' => null,
                'social_handle' => '@unilagnights',
                'city' => 'Lagos',
                'source' => 'instagram_signal',
                'stage' => 'approval_pending',
                'ai_grade' => 'B',
                'ai_score' => 79,
                'ai_reasoning' => 'High attendee volume campus event ideal for Eventio viral footer loop.',
                'draft_pitch' => 'Hi Femi! Drop your concert flyer on WhatsApp and get a live QR ticket page in 2 mins.',
                'attribution_ref' => 'ev_campus_dec',
                'attributed_revenue' => 0,
                'last_contacted_at' => null,
            ],
            [
                'external_user_id' => null,
                'name' => 'Ifeoma Nwachukwu',
                'business_name' => 'Lekki Comedy Live',
                'phone' => '+2347065550644',
                'email' => 'ifeoma@lekkicomedy.ng',
                'social_handle' => '@lekkicomedylive',
                'city' => 'Lagos',
                'source' => 'manual',
                'stage' => 'discovered',
                'ai_grade' => null,
                'ai_score' => 0,
                'ai_reasoning' => null,
                'draft_pitch' => null,
                'attribution_ref' => 'ev_manual_vip',
                'attributed_revenue' => 0,
                'last_contacted_at' => null,
            ],
        ];

        $evLeads = [];
        foreach ($evLeadsData as $item) {
            $prefill = 'Hi Eventio! Please create a quick ticket preview for ' . $item['business_name'] . '.';
            $item['wa_handoff_url'] = 'https://wa.me/2349040225843?text=' . rawurlencode($prefill);
            $evLeads[$item['business_name']] = Lead::updateOrCreate(
                ['tenant_id' => $eventio->id, 'phone' => $item['phone']],
                array_merge($item, ['tenant_id' => $eventio->id])
            );
        }

        $summit = $evLeads['Abuja Founders Summit'];
        $evConv = Conversation::firstOrCreate(
            ['tenant_id' => $eventio->id, 'lead_id' => $summit->id, 'channel' => 'whatsapp'],
            [
                'status' => 'ai_active',
                'external_thread_id' => $summit->phone,
                'last_message_at' => now()->subHour(),
                'window_expires_at' => now()->addHours(23),
            ]
        );
        if ($evConv->messages()->count() === 0) {
            Message::create([
                'conversation_id' => $evConv->id,
                'tenant_id' => $eventio->id,
                'direction' => 'inbound',
                'sender_type' => 'lead',
                'body' => 'Our last event got flooded with photoshopped transfer receipts. How does Eventio prevent that?',
                'delivery_status' => 'received',
                'created_at' => now()->subMinutes(65),
            ]);
            Message::create([
                'conversation_id' => $evConv->id,
                'tenant_id' => $eventio->id,
                'direction' => 'outbound',
                'sender_type' => 'ai_agent',
                'body' => "Every ticket on Eventio gets a unique signed QR code ONLY after RexPay confirms cleared funds — zero fake transfer screenshots at your gate. Send your event flyer here and we'll build a live preview page in 2 minutes!",
                'ai_metadata' => ['model' => 'gemini-3.6-flash', 'sandbox_mode' => true, 'intent' => 'objection_handling'],
                'delivery_status' => 'simulated',
                'created_at' => now()->subMinutes(60),
            ]);
        }

        if ($eventio->approvalItems()->count() === 0) {
            ApprovalItem::create([
                'tenant_id' => $eventio->id,
                'lead_id' => $evLeads['UNILAG Freshers Concert']->id,
                'type' => 'outbound_pitch',
                'channel' => 'instagram_dm',
                'title' => 'Campus Show Pitch: UNILAG Freshers Concert',
                'draft_content' => "Hi Femi! Saw the UNILAG Freshers Concert buzz. Skip chasing screenshots — Eventio gives you QR ticketing + instant RexPay checkout. Tap to preview: {$evLeads['UNILAG Freshers Concert']->wa_handoff_url}",
                'status' => 'pending',
            ]);
            ApprovalItem::create([
                'tenant_id' => $eventio->id,
                'lead_id' => $evLeads['Westend Fiesta Lagos']->id,
                'type' => 'cross_sell',
                'channel' => 'whatsapp',
                'title' => 'CRM Retargeting Upsell: Westend Fiesta',
                'draft_content' => "Congrats Dapo on crossing ₦340,000 in ticket sales! Want to automatically invite these buyers to your next Lagos edition using Q4I CRM?",
                'status' => 'pending',
            ]);
        }

        if ($eventio->revenueAttributions()->count() === 0) {
            RevenueAttribution::create([
                'tenant_id' => $eventio->id,
                'lead_id' => $evLeads['Westend Fiesta Lagos']->id,
                'external_order_id' => 'EVT-77210',
                'amount' => 340000,
                'platform_fee' => 17000,
                'currency' => 'NGN',
                'campaign_ref' => 'ev_lagos_fest_dec',
                'occurred_at' => now()->subDays(1),
            ]);
        }

        if ($social->activities()->count() === 0) {
            AgentActivity::create([
                'tenant_id' => $social->id,
                'lead_id' => $scLeads['zainab@zaraglow.ng']->id,
                'category' => 'revenue',
                'channel' => 'webhook',
                'title' => 'Attributed ₦220,000 order — Zara Glow Beauty',
                'details' => 'Campaign ig_lagos_skincare_dec crossed ₦485,000 GMV; queued Q4I CRM cross-sell.',
                'status' => 'success',
                'created_at' => now()->subHours(2),
            ]);
            AgentActivity::create([
                'tenant_id' => $social->id,
                'lead_id' => $mlKicks->id,
                'category' => 'closer',
                'channel' => 'whatsapp',
                'title' => 'Q4I Closer handled fake-alert objection',
                'details' => 'Explained Escrow Vault + 4-digit PIN + ₦50 flat payout to Chidinma Okafor.',
                'status' => 'success',
                'created_at' => now()->subMinutes(18),
            ]);
            AgentActivity::create([
                'tenant_id' => $social->id,
                'lead_id' => $sadiq->id,
                'category' => 'escalation',
                'channel' => 'whatsapp',
                'title' => 'VIP Escalation: Abuja Luxe Gadgets',
                'details' => 'Requested human rep for bulk CSV import & high-volume settlement.',
                'status' => 'warning',
                'created_at' => now()->subMinutes(42),
            ]);
        }

        if ($eventio->activities()->count() === 0) {
            AgentActivity::create([
                'tenant_id' => $eventio->id,
                'lead_id' => $evLeads['Westend Fiesta Lagos']->id,
                'category' => 'revenue',
                'channel' => 'webhook',
                'title' => 'Attributed ₦340,000 ticket sales — Westend Fiesta',
                'details' => 'RexPay verified QR ticket orders synced cleanly.',
                'status' => 'success',
                'created_at' => now()->subHours(6),
            ]);
        }
    }
}
