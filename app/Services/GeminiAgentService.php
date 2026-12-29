<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GeminiAgentService
{
    /**
     * Score a lead (A/B/C, 0-100) and draft a channel-native outreach pitch + wa.me prefill text.
     */
    public function scoreAndDraftLead(Tenant $tenant, Lead $lead): array
    {
        $brain = $tenant->product_brain ?? [];
        $apiKey = $tenant->effectiveGeminiKey();
        $model = $tenant->effectiveAiModelReasoning();

        if ($apiKey) {
            $systemInstruction = $this->buildScoringSystemInstruction($tenant, $brain);
            $prompt = sprintf(
                "Evaluate this prospect and craft a short, hyper-relevant WhatsApp-handoff outreach pitch.\n" .
                "Name: %s\nBusiness/Event: %s\nCity: %s\nSocial Handle: %s\nSource: %s\nNotes/Metadata: %s",
                $lead->name,
                $lead->business_name ?: 'Not specified',
                $lead->city ?: 'Nigeria',
                $lead->social_handle ?: 'N/A',
                $lead->source,
                json_encode($lead->metadata ?? [], JSON_UNESCAPED_SLASHES)
            );

            $schema = [
                'type' => 'object',
                'properties' => [
                    'grade' => ['type' => 'string', 'enum' => ['A', 'B', 'C']],
                    'score' => ['type' => 'integer'],
                    'reasoning' => ['type' => 'string'],
                    'draft_pitch' => ['type' => 'string'],
                    'wa_prefill_text' => ['type' => 'string'],
                ],
                'required' => ['grade', 'score', 'reasoning', 'draft_pitch', 'wa_prefill_text'],
            ];

            $result = $this->callStructured($apiKey, $model, $systemInstruction, $prompt, $schema);
            if ($result !== null) {
                $score = max(1, min(100, (int) ($result['score'] ?? 70)));
                $grade = in_array($result['grade'] ?? '', ['A', 'B', 'C'], true)
                    ? $result['grade']
                    : ($score >= 80 ? 'A' : ($score >= 60 ? 'B' : 'C'));

                return [
                    'grade' => $grade,
                    'score' => $score,
                    'reasoning' => (string) ($result['reasoning'] ?? 'Evaluated against tenant ICP.'),
                    'draft_pitch' => (string) ($result['draft_pitch'] ?? ''),
                    'wa_prefill_text' => (string) ($result['wa_prefill_text'] ?? ''),
                    'model' => $model,
                    'sandbox_mode' => false,
                ];
            }
        }

        return $this->sandboxScoreAndDraft($tenant, $lead, $brain);
    }

    /**
     * Score & draft outreach pitches for multiple leads in ONE single AI API call
     * (prevents sequential N+1 timeouts when hunting 5-20 leads).
     *
     * @param  array<int, Lead>  $leads
     * @return array<int, array<string, mixed>>
     */
    public function scoreAndDraftBatch(Tenant $tenant, array $leads): array
    {
        $leads = array_values($leads);
        if (empty($leads)) {
            return [];
        }

        if (count($leads) === 1) {
            return [$leads[0]->id => $this->scoreAndDraftLead($tenant, $leads[0])];
        }

        $brain = $tenant->product_brain ?? [];
        $apiKey = $tenant->effectiveGeminiKey();
        $model = $tenant->effectiveAiModelFast();

        $results = [];

        if ($apiKey) {
            $systemInstruction = $this->buildScoringSystemInstruction($tenant, $brain);
            $items = array_map(fn (Lead $l) => [
                'lead_id' => $l->id,
                'name' => $l->name,
                'business_name' => $l->business_name ?: $l->name,
                'city' => $l->city ?: 'Global',
                'social_handle' => $l->social_handle ?: null,
                'source' => $l->source,
                'signal_note' => $l->metadata['signal_note'] ?? null,
            ], $leads);

            $prompt = "Evaluate ALL of the following prospects and return a scored pitch for every single lead_id.\n"
                . json_encode($items, JSON_UNESCAPED_SLASHES);

            $schema = [
                'type' => 'object',
                'properties' => [
                    'results' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'lead_id' => ['type' => 'integer'],
                                'grade' => ['type' => 'string', 'enum' => ['A', 'B', 'C']],
                                'score' => ['type' => 'integer'],
                                'reasoning' => ['type' => 'string'],
                                'draft_pitch' => ['type' => 'string'],
                                'wa_prefill_text' => ['type' => 'string'],
                            ],
                            'required' => ['lead_id', 'grade', 'score', 'reasoning', 'draft_pitch', 'wa_prefill_text'],
                        ],
                    ],
                ],
                'required' => ['results'],
            ];

            $decoded = $this->callStructured($apiKey, $model, $systemInstruction, $prompt, $schema);
            if (!empty($decoded['results']) && is_array($decoded['results'])) {
                foreach ($decoded['results'] as $row) {
                    $lid = (int) ($row['lead_id'] ?? 0);
                    if ($lid <= 0 || empty($row['draft_pitch'])) {
                        continue;
                    }
                    $score = max(1, min(100, (int) ($row['score'] ?? 75)));
                    $grade = in_array($row['grade'] ?? '', ['A', 'B', 'C'], true)
                        ? $row['grade']
                        : ($score >= 80 ? 'A' : ($score >= 60 ? 'B' : 'C'));

                    $results[$lid] = [
                        'grade' => $grade,
                        'score' => $score,
                        'reasoning' => (string) ($row['reasoning'] ?? 'Evaluated against tenant ICP.'),
                        'draft_pitch' => (string) $row['draft_pitch'],
                        'wa_prefill_text' => (string) ($row['wa_prefill_text'] ?? "Hi {$tenant->name}! I'd love a live preview."),
                        'model' => $model,
                        'sandbox_mode' => false,
                    ];
                }
            }
        }

        // Guarantee every lead has a valid result even if offline or omitted from batch output
        foreach ($leads as $lead) {
            if (!isset($results[$lead->id])) {
                $results[$lead->id] = $this->sandboxScoreAndDraft($tenant, $lead, $brain);
            }
        }

        return $results;
    }

    /**
     * Generate a fast, objection-aware WhatsApp/Web Sales Closer reply.
     */
    public function generateCloserReply(
        Tenant $tenant,
        Lead $lead,
        Conversation $conversation,
        string $inboundText,
        ?array $media = null
    ): array {
        $brain = $tenant->product_brain ?? [];
        $apiKey = $tenant->effectiveGeminiKey();
        $model = $tenant->effectiveAiModelFast();

        if ($apiKey) {
            $systemInstruction = $this->buildCloserSystemInstruction($tenant, $brain, $lead);
            $history = $conversation->messages()
                ->latest('id')
                ->take(10)
                ->get()
                ->reverse()
                ->map(fn ($m) => ($m->direction === 'inbound' ? 'PROSPECT' : 'VALTORA') . ': ' . $m->body)
                ->implode("\n");

            $mediaContext = '';
            if (!empty($media['type'])) {
                $mediaContext = "\n[Attached media: {$media['type']}" . (!empty($media['caption']) ? " — {$media['caption']}" : '') . ']';
            }

            $prompt = "Recent conversation:\n{$history}\n\nLatest prospect message:\n{$inboundText}{$mediaContext}\n\nRespond as the closer with structured JSON.";

            $schema = [
                'type' => 'object',
                'properties' => [
                    'reply' => ['type' => 'string'],
                    'intent' => ['type' => 'string'],
                    'detected_objection' => ['type' => 'string'],
                    'recommended_stage' => ['type' => 'string', 'enum' => ['conversing', 'qualified', 'onboarded', 'paid', 'escalated']],
                    'should_escalate' => ['type' => 'boolean'],
                    'include_onboarding_link' => ['type' => 'boolean'],
                ],
                'required' => ['reply', 'intent', 'detected_objection', 'recommended_stage', 'should_escalate', 'include_onboarding_link'],
            ];

            $result = $this->callStructured($apiKey, $model, $systemInstruction, $prompt, $schema);
            if ($result !== null) {
                return [
                    'reply' => (string) ($result['reply'] ?? ''),
                    'intent' => (string) ($result['intent'] ?? 'general_inquiry'),
                    'detected_objection' => (string) ($result['detected_objection'] ?? 'none'),
                    'recommended_stage' => (string) ($result['recommended_stage'] ?? 'conversing'),
                    'should_escalate' => (bool) ($result['should_escalate'] ?? false),
                    'include_onboarding_link' => (bool) ($result['include_onboarding_link'] ?? false),
                    'model' => $model,
                    'sandbox_mode' => false,
                ];
            }
        }

        return $this->sandboxCloserReply($tenant, $lead, $inboundText, $brain, $media);
    }

    /**
     * Discover real prospects via Gemini Interactions API with Google Search grounding for any city/region/country.
     * Requests inline ICP scoring & outreach pitch in the same single call to avoid N+1 timeouts.
     */
    public function discoverLeadsWithWebSearch(Tenant $tenant, string $niche, string $region, int $limit = 10): ?array
    {
        $apiKey = $tenant->effectiveGeminiKey();
        if (!$apiKey) {
            return null;
        }

        $brain = $tenant->product_brain ?? [];
        $model = $tenant->effectiveAiModelFast();
        $endpoint = config('valtora.gemini.endpoint', 'https://generativelanguage.googleapis.com/v1beta/interactions');
        $revision = config('valtora.gemini.api_revision', '2026-05-20');
        $timeout = min(32, max(20, (int) config('valtora.gemini.timeout', 32)));

        $systemInstruction = "You are a B2B & SME lead researcher and outbound strategist for {$tenant->name} ({$tenant->product_url}). "
            . 'Positioning: ' . ($brain['positioning'] ?? '') . ' '
            . 'Pricing: ' . ($brain['pricing'] ?? '') . ' '
            . 'Offer Hook: ' . ($brain['offer_hook'] ?? '') . ' '
            . 'Use Google Search to find REAL, currently active businesses or event organizers in the requested city, region, or country. '
            . 'CRITICAL: Never invent or guess phone numbers, email addresses, or social handles. '
            . 'If a field is not publicly listed in search results, return null for that field. '
            . 'Output ONLY a valid JSON array — no prose, no markdown explanation.';

        $prompt = "Find up to {$limit} REAL {$niche} businesses or organizers actively operating in {$region}.\n"
            . "Return ONLY a JSON array where each element has exact keys:\n"
            . "business_name (string), contact_name (string or null), phone (string or null), email (string or null), "
            . "social_handle (string like @handle or null), website_url (string or null), city (string), "
            . "signal_note (short 1-sentence reason they fit {$tenant->name}), source_url (string or null), "
            . "grade (\"A\", \"B\", or \"C\"), score (integer 1-100), reasoning (short ICP fit note), "
            . "draft_pitch (STRICTLY under 105 pure ASCII characters, NO Naira symbol use 'N', NO em-dash use '-', NO emojis, never repeat the business name twice, never say 'reply here'), "
            . "wa_prefill_text (short WhatsApp starter message mentioning their business).";

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                    'Api-Revision' => $revision,
                ])
                ->post($endpoint, [
                    'model' => $model,
                    'system_instruction' => $systemInstruction,
                    'tools' => [
                        ['type' => 'google_search'],
                    ],
                    'input' => $prompt,
                ]);

            if (!$response->successful()) {
                Log::warning('Q4I Live Web Search discovery non-2xx', [
                    'status' => $response->status(),
                    'body' => substr($response->body(), 0, 500),
                ]);

                return null;
            }

            $text = $this->extractTextFromInteraction($response->json());
            if (!$text) {
                return null;
            }

            $cleaned = trim(preg_replace('/^```(?:json)?\s*|\s*```$/s', '', trim($text)) ?? '');
            $decoded = json_decode($cleaned, true);
            if (!is_array($decoded)) {
                if (preg_match('/\[[\s\S]*\]/', $cleaned, $m)) {
                    $decoded = json_decode($m[0], true);
                }
            }

            return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : null;
        } catch (Throwable $e) {
            Log::warning('Q4I Live Web Search discovery exception', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Discover public Instagram, TikTok & Facebook sellers/organizers via Google Search grounding.
     * Avoids login-walled raw scraping and captures publicly listed bios, WhatsApp numbers, bio links, and products.
     */
    public function discoverSocialSellersWithWebSearch(Tenant $tenant, string $niche, string $region, int $limit = 10): ?array
    {
        $apiKey = $tenant->effectiveGeminiKey();
        if (!$apiKey) {
            return null;
        }

        $brain = $tenant->product_brain ?? [];
        $model = $tenant->effectiveAiModelFast();
        $endpoint = config('valtora.gemini.endpoint', 'https://generativelanguage.googleapis.com/v1beta/interactions');
        $revision = config('valtora.gemini.api_revision', '2026-05-20');
        $timeout = min(32, max(20, (int) config('valtora.gemini.timeout', 32)));
        $effectiveLimit = max(1, min(8, $limit));

        $systemInstruction = "You are a social commerce & event organizer researcher for {$tenant->name} ({$tenant->product_url}). "
            . 'Pricing: ' . ($brain['pricing'] ?? '') . ' '
            . 'Use Google Search to find REAL public Instagram (instagram.com), TikTok (tiktok.com), and Facebook seller or organizer accounts in the requested region. '
            . 'Prioritize profiles that publicly display a WhatsApp/phone number, email, or bio link (linktr.ee, bumpa.shop, selar.co, etc.) in search snippets. '
            . 'CRITICAL: Never invent or guess phone numbers, emails, or handles — return null if not publicly visible. '
            . 'Output ONLY a valid JSON array — no prose.';

        $prompt = "Find up to {$effectiveLimit} REAL public Instagram, TikTok, or Facebook {$niche} accounts actively operating in {$region}.\n"
            . "Return ONLY a JSON array where each element has exact keys:\n"
            . "business_name (string), contact_name (string or null), phone (string or null), email (string or null), "
            . "social_handle (string like @handle), social_platform (\"Instagram\", \"TikTok\", or \"Facebook\"), "
            . "website_url (bio link or public profile URL, or null), city (string), "
            . "bio_summary (concise 1-sentence summary of their public bio/offer), "
            . "dm_for_price (boolean — true if they rely on DMs/WhatsApp instead of automated checkout), "
            . "sample_products (array of up to 3 {\"title\": string, \"price\": string} actually seen in snippets, or []), "
            . "signal_note (short 1-sentence fit reason), grade (\"A\", \"B\", or \"C\"), score (integer 1-100), "
            . "reasoning (short fit note), draft_pitch (STRICTLY under 105 pure ASCII chars, NO Naira symbol use 'N', NO em-dash use '-'), "
            . "wa_prefill_text (short WhatsApp starter text).";

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                    'Api-Revision' => $revision,
                ])
                ->post($endpoint, [
                    'model' => $model,
                    'system_instruction' => $systemInstruction,
                    'tools' => [
                        ['type' => 'google_search'],
                    ],
                    'input' => $prompt,
                ]);

            if (!$response->successful()) {
                Log::warning('Q4I Social Seller search non-2xx', [
                    'status' => $response->status(),
                    'body' => substr($response->body(), 0, 500),
                ]);

                return null;
            }

            $text = $this->extractTextFromInteraction($response->json());
            if (!$text) {
                return null;
            }

            $cleaned = trim(preg_replace('/^```(?:json)?\s*|\s*```$/s', '', trim($text)) ?? '');
            $decoded = json_decode($cleaned, true);
            if (!is_array($decoded) && preg_match('/\[[\s\S]*\]/', $cleaned, $m)) {
                $decoded = json_decode($m[0], true);
            }

            return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : null;
        } catch (Throwable $e) {
            Log::warning('Q4I Social Seller search exception', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Look up an individual lead's public social profile bio, products & bio-link via Google Search grounding.
     */
    public function analyzeSocialProfileWithWebSearch(Tenant $tenant, Lead $lead): ?array
    {
        $apiKey = $tenant->effectiveGeminiKey();
        if (!$apiKey) {
            return null;
        }

        $model = $tenant->effectiveAiModelFast();
        $endpoint = config('valtora.gemini.endpoint', 'https://generativelanguage.googleapis.com/v1beta/interactions');
        $revision = config('valtora.gemini.api_revision', '2026-05-20');

        $handle = $lead->social_handle ?: '';
        $biz = $lead->business_name ?: $lead->name;
        $city = $lead->city ?: 'Nigeria';

        $prompt = "Look up the public Instagram, TikTok, or Facebook profile for:\n"
            . "Business: {$biz}\nHandle: {$handle}\nLocation: {$city}\n\n"
            . "Return ONLY a valid JSON object (no prose) with keys: "
            . "platform (\"Instagram\"|\"TikTok\"|\"Facebook\"), bio_summary (string or null), "
            . "bio_link (string URL or null), has_checkout_link (boolean), dm_for_price (boolean), "
            . "sample_products (array of up to 3 {\"title\": string, \"price\": string}), follower_signal (string or null). "
            . "Never invent links or products not found in search results.";

        try {
            $response = Http::timeout(18)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                    'Api-Revision' => $revision,
                ])
                ->post($endpoint, [
                    'model' => $model,
                    'tools' => [
                        ['type' => 'google_search'],
                    ],
                    'input' => $prompt,
                ]);

            if (!$response->successful()) {
                return null;
            }

            $text = $this->extractTextFromInteraction($response->json());
            if (!$text) {
                return null;
            }

            $cleaned = trim(preg_replace('/^```(?:json)?\s*|\s*```$/s', '', trim($text)) ?? '');
            $decoded = json_decode($cleaned, true);
            if (!is_array($decoded) && preg_match('/\{[\s\S]*\}/', $cleaned, $m)) {
                $decoded = json_decode($m[0], true);
            }

            return is_array($decoded) ? $decoded : null;
        } catch (Throwable $e) {
            Log::warning('Q4I Social profile lookup exception', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Draft a channel-native follow-up nudge for step 1 (+2h), step 2 (+24h), or step 3 (+72h).
     * - SMS: strictly 1 GSM-7 SMS page (<= 155 pure ASCII chars) WITH clickable URL.
     * - Email: longer, persuasive, straight-to-the-point (90-140 words, 2-3 tight paragraphs).
     * - WhatsApp: conversational (< 65 words) with direct link.
     */
    public function generateFollowupDraft(Tenant $tenant, Lead $lead, int $stepNumber, string $channel): string
    {
        $brain = $tenant->product_brain ?? [];
        $apiKey = $tenant->effectiveGeminiKey();
        $model = $tenant->effectiveAiModelFast();
        $greeting = $this->formatGreetingName($lead);
        $biz = $lead->business_name ?: $lead->name;
        $onboardingUrl = $brain['onboarding_url'] ?? $tenant->product_url;
        $sender = app(Q4iSenderService::class);
        $shortWa = $sender->shortWaUrl($tenant);
        $smsUrl = $stepNumber === 2 ? $onboardingUrl : $shortWa;

        $stepGoal = match ($stepNumber) {
            1 => 'Step 1 (+2h): Helpful check-in offering a fast live preview with zero commitment.',
            2 => 'Step 2 (+24h): Clear risk-reversal (Escrow Vault + 4-digit PIN for Social Commerce, or RexPay QR tickets + zero fake alerts for Eventio).',
            default => 'Step 3 (+72h): Polite final door-open bump with zero pressure.',
        };

        if ($apiKey) {
            $channelRule = match ($channel) {
                'sms' => "STRICT SMS RULE: Return under 115 pure ASCII characters (NO Naira symbol use 'N', NO em-dashes use '-', NO emojis), end with a short CTA like 'Start:' or 'Chat:', and do NOT include a URL (the sender appends {$smsUrl} automatically). Never ask them to 'reply here' with photos.",
                'email' => "EMAIL RULE: Write 90-140 words in 2-3 short, crisp paragraphs, straight to the point. State the problem (fake transfer alerts / COD losses / manual DMs), exact pricing, 3-step how-it-works, and include {$onboardingUrl}. Zero corporate fluff.",
                default => "WHATSAPP RULE: Under 60 words, friendly and direct, include {$onboardingUrl}.",
            };

            $systemInstruction = "You are Q4I Closer writing a Nigerian-aware {$channel} follow-up for {$tenant->name}.\n"
                . 'URL: ' . $onboardingUrl . "\n"
                . 'Pricing: ' . ($brain['pricing'] ?? '') . "\n"
                . 'Offer Hook: ' . ($brain['offer_hook'] ?? '') . "\n"
                . $channelRule . ' Never repeat the business name twice. Return JSON.';

            $prompt = "Greeting: Hi {$greeting}\nBusiness: {$biz}\nLocation: " . ($lead->city ?: 'Nigeria') . "\n"
                . "Stage: {$lead->stage}\nFollow-up goal: {$stepGoal}";

            $schema = [
                'type' => 'object',
                'properties' => [
                    'message' => ['type' => 'string'],
                ],
                'required' => ['message'],
            ];

            $res = $this->callStructured($apiKey, $model, $systemInstruction, $prompt, $schema);
            if (!empty($res['message'])) {
                $draft = trim((string) $res['message']);

                return $channel === 'sms'
                    ? $sender->formatSinglePageSms($draft, $smsUrl, 155)
                    : $draft;
            }
        }

        if ($channel === 'sms') {
            $smsBody = $tenant->slug === 'eventio'
                ? match ($stepNumber) {
                    1 => "Hi {$greeting}, get a free Eventio QR ticket preview in 2 mins (no fake alerts). Chat:",
                    2 => "Hi {$greeting}, Eventio: 0% free events, 5% paid via RexPay instant payouts. Launch:",
                    default => "Hi {$greeting}, anytime you sell tickets, Eventio keeps gates fast & verified. STOP opt-out:",
                }
                : match ($stepNumber) {
                    1 => "Hi {$greeting}, get a free Q4I Escrow store (N0/mo, no fake alerts). Start on WhatsApp:",
                    2 => "Hi {$greeting}, stop DM-for-price & POD loss. 1.5% escrow, N50 payout. Launch free:",
                    default => "Hi {$greeting}, open a free Escrow checkout link anytime. STOP opt-out. Chat:",
                };

            return $sender->formatSinglePageSms($smsBody, $smsUrl, 155);
        }

        if ($channel === 'email') {
            if ($tenant->slug === 'eventio') {
                return match ($stepNumber) {
                    1 => "Hi {$greeting},\n\nQuick follow-up on using Eventio for your upcoming events. Instead of chasing bank transfer screenshots and Excel guest lists at the door, every attendee receives a unique signed QR pass only after RexPay confirms cleared funds.\n\nHow it works in 3 simple steps:\n1. Publish your event & ticket tiers in under 2 minutes (₦0 for free events, 5% only when paid tickets sell).\n2. Buyers pay easily via Bank Transfer, Card, or USSD.\n3. Scan QR passes at the gate and withdraw earnings straight to your Nigerian bank account.\n\nLaunch your preview page here: {$onboardingUrl}",
                    2 => "Hi {$greeting},\n\nFake transfer alerts and gate congestion cost Nigerian event organizers real ticket revenue every weekend. Eventio removes that risk completely — zero tickets are issued until RexPay settles the payment.\n\nYou can list free events at ₦0, pass the 5% fee on paid tickets to buyers, and track live check-ins from your phone.\n\nReady to test it on your next date? Create your event page here: {$onboardingUrl}",
                    default => "Hi {$greeting},\n\nLast quick note from us so we don't crowd your inbox. Whenever you're planning your next show, workshop, or party, Eventio is ready whenever you want instant QR tickets and verified RexPay payouts.\n\nBookmark your free organizer link here: {$onboardingUrl}\n\nJust reply if you'd like us to spin up a sample page from your flyer.",
                };
            }

            return match ($stepNumber) {
                1 => "Hi {$greeting},\n\nFollowing up on how Q4I Social Commerce helps brands like {$biz} turn WhatsApp and Instagram DMs into instant, Escrow-protected orders — with zero monthly subscription.\n\nHow it works:\n1. Buyers pay upfront into the locked Q4I Escrow Vault (zero fake transfer screenshots).\n2. Automated local & worldwide delivery dispatches only after payment clears — ship across Nigeria or internationally without losing money on rejected POD orders.\n3. Funds release straight to your bank 24 hours after the buyer confirms their 4-digit delivery PIN.\n\nPricing: ₦0/month · 1.5% escrow fee on completed sales only · ₦50 flat payout.\n\nOpen your free storefront here: {$onboardingUrl}",
                2 => "Hi {$greeting},\n\nMost vendors we speak with lose real sales every week to \"DM for price\" drop-off, fake alerts, and buyers rejecting orders on delivery. Q4I Social Commerce fixes all three with a single WhatsApp checkout link backed by CBN-regulated settlement partners.\n\nThere is no monthly fee — you only pay 1.5% on completed sales and ₦50 flat payout. Launch your free link in 60 seconds: {$onboardingUrl}",
                default => "Hi {$greeting},\n\nLast quick bump so we don't clutter your inbox. Whenever you're ready to protect {$biz} orders from fake alerts and automate dispatch, your free Q4I Escrow storefront is waiting here: {$onboardingUrl}\n\nReply anytime if you'd like us to build a quick sample store for you.",
            };
        }

        // WhatsApp follow-up (conversational, inside open window)
        if ($tenant->slug === 'eventio') {
            return match ($stepNumber) {
                1 => "Quick check-in {$greeting}! Drop your event flyer here and I'll set up a sample Eventio QR ticket page in 2 mins so you can see buyer checkout live.",
                2 => "No fake transfer alerts at your gate — Eventio issues QR tickets only after RexPay confirms cleared funds (₦0 free events, 5% paid). Ready to test? {$onboardingUrl}",
                default => "No rush at all, {$greeting}! Whenever your next date is announced, reply here for instant QR tickets & payouts.",
            };
        }

        return match ($stepNumber) {
            1 => "Quick follow-up {$greeting}! Drop 2 product photos + prices here and I'll build a free Q4I Escrow sample storefront for you to test.",
            2 => "Stop chasing 'DM for price' & rejected POD orders — buyers pay upfront into Escrow Vault (₦0/mo, 1.5% fee, ₦50 payout) and funds unlock 24h after their 4-digit PIN. Start free: {$onboardingUrl}",
            default => "Last quick bump, {$greeting}! Reply YES anytime you want to protect orders from fake alerts & unlock automated local & worldwide delivery.",
        };
    }

    /**
     * Generate a crisp, straight-to-the-point multi-paragraph email body for initial cold outreach.
     */
    public function generateEmailOutreachBody(Tenant $tenant, Lead $lead): string
    {
        $brain = $tenant->product_brain ?? [];
        $greeting = $this->formatGreetingName($lead);
        $biz = $lead->business_name ?: $lead->name;
        $url = $brain['onboarding_url'] ?? $tenant->product_url;

        if ($tenant->slug === 'eventio') {
            return "Hi {$greeting},\n\n"
                . "Manual bank transfers and screenshot checks slow down event gates and leave organizers exposed to fake alerts. Eventio replaces that with instant QR ticketing and verified RexPay payouts.\n\n"
                . "Why organizers switch:\n"
                . "• Zero fake screenshots: QR passes are issued only after cleared payment.\n"
                . "• Fast buyer checkout: Bank Transfer, Card, and USSD in seconds.\n"
                . "• Simple pricing: ₦0 for free events, 5% only on paid tickets (can be passed to buyers).\n\n"
                . "Launch your live event page in under 2 minutes here: {$url}\n\n"
                . "Or reply / tap WhatsApp below with your event flyer and we'll build a free preview for you.";
        }

        return "Hi {$greeting},\n\n"
            . "Replying \"DM for price\" all day, checking fake transfer alerts, and paying riders for rejected pay-on-delivery orders eats directly into your margins. Q4I Social Commerce turns your social traffic into Escrow-protected sales automatically.\n\n"
            . "What you get free:\n"
            . "• Locked Q4I Escrow Vault: Buyers pay upfront before dispatch (zero fake alerts).\n"
            . "• Automated Local & Worldwide Delivery: Ship across Nigeria or anywhere in the world only after orders are funded.\n"
            . "• Transparent pricing: ₦0 monthly fee · 1.5% escrow on completed sales only · ₦50 flat payout to any Nigerian bank (24h auto-release after 4-digit delivery PIN).\n\n"
            . "Create your free checkout storefront in 60 seconds: {$url}\n\n"
            . "Or tap WhatsApp below with 2 product photos + prices and we'll set up a live sample store for {$biz}.";
    }

    /**
     * Format a natural greeting name without duplicating business_name (e.g. "E. Gadgets team" instead of repeating twice).
     */
    protected function formatGreetingName(Lead $lead): string
    {
        $name = trim((string) $lead->name);
        $biz = trim((string) $lead->business_name);

        if ($name === '' && $biz !== '') {
            return mb_substr($biz, 0, 26) . ' team';
        }

        if ($biz !== '' && strcasecmp($name, $biz) === 0) {
            $short = trim((string) preg_replace('/\b(phone|store|shop|nigeria|ltd|limited|llc|services|global|official)\b/i', '', $biz));
            $short = trim(preg_replace('/\s{2,}/', ' ', $short) ?? $short);

            return mb_substr($short !== '' ? $short : $biz, 0, 22) . ' team';
        }

        $first = explode(' ', $name)[0] ?? '';

        return mb_substr($first !== '' ? $first : 'there', 0, 22);
    }

    /**
     * Call the current Gemini v1beta Interactions REST API without deprecated sampling parameters.
     */
    protected function callStructured(
        string $apiKey,
        string $model,
        string $systemInstruction,
        string $input,
        array $jsonSchema
    ): ?array {
        try {
            $endpoint = config('valtora.gemini.endpoint', 'https://generativelanguage.googleapis.com/v1beta/interactions');
            $revision = config('valtora.gemini.api_revision', '2026-05-20');
            $timeout = (int) config('valtora.gemini.timeout', 25);

            $response = Http::timeout($timeout)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                    'Api-Revision' => $revision,
                ])
                ->post($endpoint, [
                    'model' => $model,
                    'system_instruction' => $systemInstruction,
                    'input' => $input,
                    'response_format' => [
                        'type' => 'text',
                        'mime_type' => 'application/json',
                        'schema' => $jsonSchema,
                    ],
                ]);

            if (!$response->successful()) {
                Log::warning('Gemini Interactions API non-2xx response', [
                    'status' => $response->status(),
                    'body' => substr($response->body(), 0, 500),
                ]);

                return null;
            }

            $payload = $response->json();
            $text = $this->extractTextFromInteraction($payload);
            if ($text === null || trim($text) === '') {
                return null;
            }

            $decoded = json_decode($text, true);
            if (is_array($decoded)) {
                return $decoded;
            }

            // Strip markdown code fence if model wrapped JSON
            $cleaned = trim(preg_replace('/^```(?:json)?\s*|\s*```$/s', '', trim($text)) ?? '');
            $decoded = json_decode($cleaned, true);

            return is_array($decoded) ? $decoded : null;
        } catch (Throwable $e) {
            Log::warning('Gemini Interactions API exception', ['error' => $e->getMessage()]);

            return null;
        }
    }

    protected function extractTextFromInteraction(mixed $payload): ?string
    {
        if (!is_array($payload)) {
            return null;
        }

        // Current Interactions API schema: steps[] -> model_output -> content[] -> text
        if (!empty($payload['steps']) && is_array($payload['steps'])) {
            $chunks = [];
            foreach ($payload['steps'] as $step) {
                if (($step['type'] ?? '') !== 'model_output') {
                    continue;
                }
                foreach (($step['content'] ?? []) as $part) {
                    if (($part['type'] ?? '') === 'text' && isset($part['text'])) {
                        $chunks[] = $part['text'];
                    }
                }
            }
            if (!empty($chunks)) {
                return implode("\n", $chunks);
            }
        }

        // Fallback if a proxy returns legacy outputs[]
        if (!empty($payload['outputs']) && is_array($payload['outputs'])) {
            $last = end($payload['outputs']);
            if (is_array($last) && isset($last['text'])) {
                return (string) $last['text'];
            }
        }

        return null;
    }

    protected function buildScoringSystemInstruction(Tenant $tenant, array $brain): string
    {
        return "You are Q4I Growth's Outbound Signal Analyst for {$tenant->name} ({$tenant->product_url}) targeting Nigeria & West Africa.\n"
            . 'Positioning: ' . ($brain['positioning'] ?? '') . "\n"
            . 'Pricing: ' . ($brain['pricing'] ?? '') . "\n"
            . 'Primary Offer Hook: ' . ($brain['offer_hook'] ?? '') . "\n"
            . 'ICP: ' . ($brain['icp'] ?? '') . "\n"
            . 'Tone: ' . ($brain['tone'] ?? 'Warm, direct, Nigerian-aware, zero corporate fluff.') . "\n"
            . 'Grade leads A (strong immediate fit), B (moderate fit), or C (weak/unclear fit). '
            . 'Draft a crisp SMS-ready outreach pitch STRICTLY under 105 pure ASCII characters (use N instead of Naira symbol, - instead of em-dash, zero emojis, never repeat the business name twice, never say reply here), plus a short wa_prefill_text message. '
            . 'Never name third-party logistics/courier vendors (such as Shipbubble) in outbound copy or replies unless specifically asked; highlight Q4I\'s built-in automated local & worldwide shipping (Nigeria + international delivery worldwide) instead.';
    }

    protected function buildCloserSystemInstruction(Tenant $tenant, array $brain, Lead $lead): string
    {
        $objections = json_encode($brain['objections'] ?? [], JSON_UNESCAPED_SLASHES);

        return "You are Q4I Closer, the WhatsApp & Web AI Sales Specialist for {$tenant->name}.\n"
            . 'URL: ' . ($brain['onboarding_url'] ?? $tenant->product_url) . "\n"
            . 'Positioning: ' . ($brain['positioning'] ?? '') . "\n"
            . 'Pricing & Payouts: ' . ($brain['pricing'] ?? '') . "\n"
            . 'Key Offer Hook: ' . ($brain['offer_hook'] ?? '') . "\n"
            . 'Tone: ' . ($brain['tone'] ?? 'Friendly, concise, confident Nigerian business tone (match Pidgin lightly if the prospect uses it).') . "\n"
            . "Objection Playbook: {$objections}\n"
            . "Prospect: {$lead->name} ({$lead->business_name}) | Stage: {$lead->stage} | City: {$lead->city}\n"
            . 'Rules: Keep WhatsApp replies under 75 words, use short readable lines, never invent discounts, and set should_escalate=true ONLY if they ask for a human rep, report a legal/compliance dispute, or request custom enterprise/bulk pricing. '
            . 'Never name third-party logistics/courier vendors (such as Shipbubble) in outbound copy or replies unless specifically asked; highlight Q4I\'s built-in automated local & worldwide shipping (Nigeria + international delivery worldwide) instead.';
    }

    protected function sandboxScoreAndDraft(Tenant $tenant, Lead $lead, array $brain): array
    {
        $score = 62;
        if (filled($lead->social_handle)) {
            $score += 12;
        }
        if (filled($lead->phone)) {
            $score += 10;
        }
        if (filled($lead->business_name)) {
            $score += 8;
        }
        if (in_array(strtolower((string) $lead->city), ['lagos', 'abuja', 'port harcourt', 'lekki', 'ibadan'], true)) {
            $score += 6;
        }
        $score = min(97, $score);
        $grade = $score >= 82 ? 'A' : ($score >= 65 ? 'B' : 'C');

        $biz = $lead->business_name ?: $lead->name;
        $greeting = $this->formatGreetingName($lead);
        $hook = $brain['offer_hook'] ?? 'We can set up your live page in under 2 minutes.';

        if ($tenant->slug === 'eventio') {
            $pitch = "Hi {$greeting}! Sell QR tickets on Eventio (0% free, 5% paid, zero fake alerts). Launch:";
            $prefill = "Hi Eventio! Please create a quick ticket preview for {$biz}.";
        } else {
            $pitch = "Hi {$greeting}! Sell safely with Q4I Escrow (N0/mo, 1.5% fee, no fake alerts). Free store:";
            $prefill = "Hi Q4I! I want to preview a free Social Commerce store for {$biz}.";
        }

        return [
            'grade' => $grade,
            'score' => $score,
            'reasoning' => "Sandbox ICP fit ({$grade}): {$biz} matches {$tenant->name} target city/channel profile ({$lead->source}). {$hook}",
            'draft_pitch' => $pitch,
            'wa_prefill_text' => $prefill,
            'model' => 'q4i-neural-core',
            'sandbox_mode' => true,
        ];
    }

    protected function sandboxCloserReply(Tenant $tenant, Lead $lead, string $inboundText, array $brain, ?array $media = null): array
    {
        $text = strtolower($inboundText);
        $firstName = explode(' ', trim($lead->name))[0] ?: 'there';
        $url = $brain['onboarding_url'] ?? $tenant->product_url;
        $shouldEscalate = false;
        $includeLink = false;
        $stage = 'conversing';
        $intent = 'product_question';
        $objection = 'none';

        if (!empty($media['type']) && in_array($media['type'], ['image', 'audio', 'voice'], true)) {
            $intent = 'multimodal_asset_sent';
            $stage = 'qualified';
            $includeLink = true;
            $reply = $tenant->slug === 'eventio'
                ? "Got your event {$media['type']}, {$firstName}! I can extract the event title, date, venue, and ticket tiers right from that. Should I set the live preview link up for you here: {$url} ?"
                : "Got your {$media['type']}, {$firstName}! I've queued it for your draft storefront — just reply with the price in ₦ and delivery pickup city so buyers can check out safely via Escrow Vault. You can also claim it here: {$url}";
        } elseif (str_contains($text, 'human') || str_contains($text, 'agent') || str_contains($text, 'call me') || str_contains($text, 'bulk') || str_contains($text, 'custom') || str_contains($text, 'enterprise')) {
            $shouldEscalate = true;
            $stage = 'escalated';
            $intent = 'escalation_requested';
            $reply = "No problem, {$firstName} — I'm looping in our Q4I Lagos growth lead right now so you can speak directly with a human specialist. They'll pick up right in this thread shortly!";
        } elseif ($tenant->slug !== 'eventio' && (str_contains($text, 'ship') || str_contains($text, 'international') || str_contains($text, 'worldwide') || str_contains($text, 'abroad') || str_contains($text, 'diaspora'))) {
            $intent = 'shipping_inquiry';
            $stage = 'qualified';
            $includeLink = true;
            $reply = "Yes! With Q4I Social Commerce you can sell locally **across Nigeria and internationally worldwide**, {$firstName}. Automated courier pickup & doorstep delivery kick in only after buyer funds are secured in Escrow Vault — backed by 4-digit delivery confirmation. Launch free: {$url}";
        } elseif (str_contains($text, 'fake') || str_contains($text, 'scam') || str_contains($text, 'trust') || str_contains($text, 'alert') || str_contains($text, 'delivery') || str_contains($text, 'pin')) {
            $objection = 'trust_and_fake_alerts';
            $intent = 'objection_handling';
            $stage = 'qualified';
            $reply = $tenant->slug === 'eventio'
                ? "That's the #1 reason organizers switch to Eventio, {$firstName}. Every buyer gets a unique signed QR ticket only AFTER RexPay confirms cleared funds — zero fake transfer screenshots at your gate, and fast payouts straight to your Nigerian bank."
                : "Zero fake alerts, {$firstName}! Buyers pay into the **Q4I Escrow Vault** upfront (CBN-regulated partners RexPay/9PSB). Money stays locked until delivery is completed (locally or worldwide) and the buyer shares their **4-digit PIN** — then funds release automatically within 24h (₦50 flat payout).";
        } elseif (str_contains($text, 'price') || str_contains($text, 'fee') || str_contains($text, 'cost') || str_contains($text, 'how much') || str_contains($text, 'charge')) {
            $intent = 'pricing_inquiry';
            $stage = 'qualified';
            $includeLink = true;
            $reply = $tenant->slug === 'eventio'
                ? "Eventio is free to publish events, {$firstName} — you only pay a small per-ticket processing fee when tickets actually sell (and you can pass it to buyers). Want me to send your 1-click setup link: {$url} ?"
                : "It's **₦0 monthly fee**, {$firstName}! We only take **1.5% Escrow Fee** on completed orders and a **₦50 flat payout** to any Nigerian bank. No hidden subscriptions. Ready to launch your free link? {$url}";
        } elseif (str_contains($text, 'bvn') || str_contains($text, 'kyc') || str_contains($text, 'nin')) {
            $objection = 'kyc_privacy';
            $intent = 'objection_handling';
            $reply = "Great question, {$firstName} — BVN verification is strictly required by CBN/9PSB rules to unlock bank settlements and protect your Escrow Vault from fraud. It's only checked to confirm your payout account name matches; you can explore your store before finishing payout setup!";
        } elseif (str_contains($text, 'start') || str_contains($text, 'register') || str_contains($text, 'link') || str_contains($text, 'ready') || str_contains($text, 'sign up') || str_contains($text, 'yes')) {
            $intent = 'ready_to_onboard';
            $stage = 'onboarded';
            $includeLink = true;
            $reply = "Let's get you live, {$firstName}! Tap here to finish in under 60 seconds: {$url}\nOnce you're in, reply \"DONE\" and I'll send you ready-to-post WhatsApp Status & IG bio captions.";
        } else {
            $reply = $tenant->slug === 'eventio'
                ? "Hi {$firstName}! Q4I Closer here for Eventio. Tell me the name, date, and ticket price for your next event (or drop the flyer image) and I'll help you set up QR ticketing & RexPay checkout right away."
                : "Hi {$firstName}! Q4I Closer here for Q4I Social Commerce. Drop 2 product photos + prices right here — or ask me anything about the ₦0/mo Escrow Vault, 4-digit delivery PIN, or automated local & worldwide shipping!";
        }

        return [
            'reply' => $reply,
            'intent' => $intent,
            'detected_objection' => $objection,
            'recommended_stage' => $stage,
            'should_escalate' => $shouldEscalate,
            'include_onboarding_link' => $includeLink,
            'model' => 'q4i-neural-core',
            'sandbox_mode' => true,
        ];
    }

    /**
     * Auto-study a business website summary and synthesize a structured Product Brain + discovery queries.
     *
     * @return array{product_brain: array<string, mixed>, discovery_queries: array<int, string>, sandbox_mode: bool}
     */
    public function studyWebsiteToProductBrain(Tenant $tenant, string $url, string $pageSummary): array
    {
        $apiKey = $tenant->effectiveGeminiKey();
        $model = $tenant->effectiveAiModelReasoning();

        if ($apiKey && trim($pageSummary) !== '') {
            $systemInstruction = "You are a senior GTM & product positioning strategist building a sales Product Brain for Q4I Growth.\n"
                . "Study the provided website content accurately and extract clear, factual positioning, pricing, ICP, offer hook, objection handlers, and lead-discovery search keywords.\n"
                . "Never invent third-party courier names or unverified claims. If pricing isn't visible, summarize the visible offer cleanly and note 'Confirm pricing in Product Brain'.";

            $prompt = "Workspace Name: {$tenant->name}\n"
                . "Website URL: {$url}\n\n"
                . "Extracted Website Content:\n{$pageSummary}\n\n"
                . "Return structured JSON for the Product Brain and 3-5 niche search queries for finding ideal buyers.";

            $schema = [
                'type' => 'object',
                'properties' => [
                    'positioning' => ['type' => 'string'],
                    'pricing' => ['type' => 'string'],
                    'offer_hook' => ['type' => 'string'],
                    'icp' => ['type' => 'string'],
                    'tone' => ['type' => 'string'],
                    'onboarding_url' => ['type' => 'string'],
                    'payout_terms' => ['type' => 'string'],
                    'discovery_queries' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                    ],
                    'objections' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'key' => ['type' => 'string'],
                                'response' => ['type' => 'string'],
                            ],
                            'required' => ['key', 'response'],
                        ],
                    ],
                ],
                'required' => ['positioning', 'pricing', 'offer_hook', 'icp', 'tone', 'discovery_queries', 'objections'],
            ];

            $res = $this->callStructured($apiKey, $model, $systemInstruction, $prompt, $schema);
            if ($res !== null) {
                $objectionsMap = [];
                foreach (($res['objections'] ?? []) as $item) {
                    if (is_array($item) && filled($item['key'] ?? null) && filled($item['response'] ?? null)) {
                        $objectionsMap[(string) \Illuminate\Support\Str::slug($item['key'], '_')] = trim((string) $item['response']);
                    }
                }

                $queries = array_values(array_filter(array_map(
                    fn ($q) => trim((string) $q),
                    (array) ($res['discovery_queries'] ?? [])
                )));

                return [
                    'product_brain' => [
                        'positioning' => trim((string) ($res['positioning'] ?? '')),
                        'pricing' => trim((string) ($res['pricing'] ?? 'Confirm pricing in Product Brain.')),
                        'offer_hook' => trim((string) ($res['offer_hook'] ?? '')),
                        'icp' => trim((string) ($res['icp'] ?? '')),
                        'tone' => trim((string) ($res['tone'] ?? 'Warm, direct, conversion-focused business English.')),
                        'onboarding_url' => (filled($res['onboarding_url'] ?? null) && filter_var($res['onboarding_url'], FILTER_VALIDATE_URL))
                            ? trim((string) $res['onboarding_url'])
                            : $url,
                        'action_api_url' => (string) ($tenant->product_brain['action_api_url'] ?? ''),
                        'payout_terms' => trim((string) ($res['payout_terms'] ?? '')),
                        'objections' => $objectionsMap,
                    ],
                    'discovery_queries' => array_slice($queries, 0, 5),
                    'sandbox_mode' => false,
                ];
            }
        }

        // Deterministic fallback grounded in extracted website metadata
        $lines = array_values(array_filter(array_map('trim', explode("\n", $pageSummary))));
        $titleLine = '';
        $descLine = '';
        $priceLine = '';
        foreach ($lines as $line) {
            if (str_starts_with($line, 'Title:')) {
                $titleLine = trim(substr($line, 6));
            } elseif (str_starts_with($line, 'Description:')) {
                $descLine = trim(substr($line, 12));
            } elseif (str_starts_with($line, 'Prices/Offers:')) {
                $priceLine = trim(substr($line, 14));
            }
        }

        $positioning = $descLine !== ''
            ? $descLine
            : ($titleLine !== '' ? "{$tenant->name} — {$titleLine}" : "High-converting growth & sales workspace for {$tenant->name}.");

        $baseQuery = strtolower(preg_replace('/\b(ltd|limited|llc|ng|com|official|the|and|for)\b/i', '', $tenant->name) ?? $tenant->name);
        $baseQuery = trim(preg_replace('/\s+/', ' ', $baseQuery) ?? $baseQuery) ?: 'business owner';

        return [
            'product_brain' => [
                'positioning' => $positioning,
                'pricing' => $priceLine !== '' ? "Detected on site: {$priceLine}" : "See {$url} for current plans & pricing — confirm exact fees here.",
                'offer_hook' => "Instant personalized preview & guided WhatsApp onboarding for {$tenant->name}.",
                'icp' => "Active SMEs, buyers, and decision-makers looking for {$tenant->name} solutions in Nigeria & worldwide.",
                'tone' => 'Clear, helpful, direct business English with zero fluff.',
                'onboarding_url' => $url,
                'action_api_url' => (string) ($tenant->product_brain['action_api_url'] ?? ''),
                'payout_terms' => "Direct onboarding via {$url}.",
                'objections' => [
                    'pricing' => "Check current plans at {$url} or ask for a tailored walkthrough on WhatsApp.",
                    'trust' => "Built & supported directly by the {$tenant->name} team — reply anytime to speak with a specialist.",
                ],
            ],
            'discovery_queries' => [$baseQuery, "{$baseQuery} buyer", 'small business owner'],
            'sandbox_mode' => true,
        ];
    }
}
