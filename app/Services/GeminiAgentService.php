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
        $timeout = max(45, (int) config('valtora.gemini.timeout', 45));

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
            . "draft_pitch (concise outreach pitch under 50 words tailored to them), "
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
     * Draft a short, channel-native follow-up nudge for step 1 (+2h), step 2 (+24h), or step 3 (+72h).
     */
    public function generateFollowupDraft(Tenant $tenant, Lead $lead, int $stepNumber, string $channel): string
    {
        $brain = $tenant->product_brain ?? [];
        $apiKey = $tenant->effectiveGeminiKey();
        $model = $tenant->effectiveAiModelFast();
        $biz = $lead->business_name ?: $lead->name;
        $firstName = explode(' ', trim($lead->name))[0] ?: 'there';
        $url = $brain['onboarding_url'] ?? $tenant->product_url;

        $stepGoal = match ($stepNumber) {
            1 => 'Step 1 (+2h): Gentle, helpful check-in offering to build a quick live preview with zero commitment.',
            2 => 'Step 2 (+24h): Risk-reversal & social proof (Escrow Vault / 4-digit PIN for Social Commerce, or RexPay QR tickets / zero fake alerts for Eventio).',
            default => 'Step 3 (+72h): Polite final bump leaving the door open — zero pressure, easy reply option.',
        };

        if ($apiKey) {
            $systemInstruction = "You are Q4I Closer writing a concise Nigerian-aware {$channel} follow-up for {$tenant->name}.\n"
                . 'URL: ' . $url . "\n"
                . 'Pricing: ' . ($brain['pricing'] ?? '') . "\n"
                . 'Offer Hook: ' . ($brain['offer_hook'] ?? '') . "\n"
                . "Rules: Under 48 words for SMS/WhatsApp (under 90 words for email). No corporate fluff, no fake urgency, include a natural reply CTA. Return JSON.";

            $prompt = "Prospect: {$lead->name} ({$biz}) in " . ($lead->city ?: 'Nigeria') . "\n"
                . "Current stage: {$lead->stage}\n"
                . "Follow-up goal: {$stepGoal}";

            $schema = [
                'type' => 'object',
                'properties' => [
                    'message' => ['type' => 'string'],
                ],
                'required' => ['message'],
            ];

            $res = $this->callStructured($apiKey, $model, $systemInstruction, $prompt, $schema);
            if (!empty($res['message'])) {
                return trim((string) $res['message']);
            }
        }

        if ($tenant->slug === 'eventio') {
            return match ($stepNumber) {
                1 => "Quick check-in {$firstName} — if you drop the flyer for {$biz} here, I can prepare a sample Eventio QR ticket page in 2 mins so you can see how buyers check out.",
                2 => "Most Lagos organizers switch to Eventio to end fake transfer alerts at the gate. Every QR ticket is only issued after RexPay confirms cleared funds. Want to test a live link for {$biz}? {$url}",
                default => "No rush at all, {$firstName}. Whenever {$biz} announces your next date, just reply here and we'll set up QR ticketing & payouts cleanly. Reply STOP anytime to opt out.",
            };
        }

        return match ($stepNumber) {
            1 => "Quick follow-up {$firstName} — happy to build a free sample Q4I storefront for {$biz} from just 2 product photos + prices so you can test the Escrow checkout link yourself.",
            2 => "Tired of 'DM for price' and rejected pay-on-delivery orders? With Q4I Social Commerce, buyers pay upfront into Escrow Vault (₦0/mo, 1.5% escrow fee, ₦50 payout) and funds unlock 24h after their 4-digit delivery PIN. Ready? {$url}",
            default => "Last quick bump, {$firstName} — if you ever want to protect {$biz} sales from fake alerts and automate Shipbubble dispatch, just reply YES here. Reply STOP anytime to opt out.",
        };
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
            . 'Draft a concise outreach pitch (under 55 words) designed to earn a tap into WhatsApp, plus a short wa_prefill_text message.';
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
            . 'Rules: Keep WhatsApp replies under 75 words, use short readable lines, never invent discounts, and set should_escalate=true ONLY if they ask for a human rep, report a legal/compliance dispute, or request custom enterprise/bulk pricing.';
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
        $hook = $brain['offer_hook'] ?? 'We can set up your live page in under 2 minutes.';

        if ($tenant->slug === 'eventio') {
            $pitch = "Hi {$lead->name}, saw {$biz} coming up in " . ($lead->city ?: 'your city') . "! Stop juggling fake bank transfer screenshots at the gate — Eventio gives you QR tickets + instant RexPay payouts with zero spreadsheet stress. Tap below and send your flyer, I'll spin up a preview page in 2 mins.";
            $prefill = "Hi Eventio! Please create a quick ticket preview for {$biz}.";
        } else {
            $pitch = "Hi {$lead->name}, love what you're doing with {$biz}! Instead of chasing 'DM for price' & risky pay-on-delivery orders, Q4I Social Commerce gives you a free WhatsApp checkout store (₦0/mo, 1.5% escrow only on completed sales, ₦50 payout). Tap below to see a live sample store built from 2 photos.";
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
        } elseif (str_contains($text, 'fake') || str_contains($text, 'scam') || str_contains($text, 'trust') || str_contains($text, 'alert') || str_contains($text, 'delivery') || str_contains($text, 'pin')) {
            $objection = 'trust_and_fake_alerts';
            $intent = 'objection_handling';
            $stage = 'qualified';
            $reply = $tenant->slug === 'eventio'
                ? "That's the #1 reason organizers switch to Eventio, {$firstName}. Every buyer gets a unique signed QR ticket only AFTER RexPay confirms cleared funds — zero fake transfer screenshots at your gate, and fast payouts straight to your Nigerian bank."
                : "Zero fake alerts, {$firstName}! Buyers pay into the **Q4I Escrow Vault** upfront (CBN-regulated partners RexPay/9PSB). Money stays locked until Shipbubble delivers and the buyer shares their **4-digit PIN** — then funds release automatically within 24h (₦50 flat payout).";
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
                : "Hi {$firstName}! Q4I Closer here for Q4I Social Commerce. Drop 2 product photos + prices right here — or ask me anything about the ₦0/mo Escrow Vault, 4-digit delivery PIN, or Shipbubble dispatch!";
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
}
