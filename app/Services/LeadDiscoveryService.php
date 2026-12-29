<?php

namespace App\Services;

use App\Models\ApprovalItem;
use App\Models\Lead;
use App\Models\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class LeadDiscoveryService
{
    public function __construct(
        protected GeminiAgentService $gemini,
        protected WhatsAppCloudService $whatsapp,
        protected Q4iSenderService $sender,
        protected ProspectAnalyzerService $analyzer
    ) {
    }

    /**
     * Discover real prospects using Google Places API (New), Live Web Search grounding, or deterministic Sandbox fallback.
     * Supports any City, Region, or Country and batch sizes up to 20.
     */
    public function discoverForTenant(
        Tenant $tenant,
        ?string $customNiche = null,
        ?string $customCity = null,
        int $limit = 10,
        string $sourceMode = 'auto'
    ): array {
        $startedAt = microtime(true);
        $budgetSeconds = 46.0;
        $limit = max(1, min(20, $limit));
        $sourceMode = $sourceMode === 'social' ? 'social' : 'auto';
        $queries = $tenant->effectiveDiscoveryQueries();
        $cities = $tenant->effectiveDiscoveryCities();

        $daySeed = (int) now()->dayOfYear;
        $niche = trim((string) $customNiche) ?: $queries[$daySeed % count($queries)];
        $city = trim((string) $customCity) ?: $cities[$daySeed % count($cities)];

        $engine = 'sandbox_signal';
        $candidates = [];
        $liveSearchAttempted = false;

        // Dedicated Instagram, TikTok & Facebook Sellers mode (Google Search grounding + bio links)
        if ($sourceMode === 'social') {
            if ($tenant->isGeminiLive()) {
                $liveSearchAttempted = true;
                $socialLeads = $this->gemini->discoverSocialSellersWithWebSearch($tenant, $niche, $city, $limit);
                if (!empty($socialLeads)) {
                    $engine = 'social_search';
                    $candidates = array_map(fn (array $row) => [
                        'place_id' => null,
                        'business_name' => trim((string) ($row['business_name'] ?? '')),
                        'contact_name' => trim((string) ($row['contact_name'] ?? '')) ?: null,
                        'phone' => filled($row['phone'] ?? null) ? $this->sender->normalizePhone((string) $row['phone']) : null,
                        'email' => filled($row['email'] ?? null) ? trim((string) $row['email']) : null,
                        'social_handle' => filled($row['social_handle'] ?? null) ? ('@' . ltrim(trim((string) $row['social_handle']), '@')) : null,
                        'social_platform' => trim((string) ($row['social_platform'] ?? 'Instagram')),
                        'website_url' => filled($row['website_url'] ?? null) ? trim((string) $row['website_url']) : null,
                        'city' => trim((string) ($row['city'] ?? $city)) ?: $city,
                        'source' => 'social_search',
                        'bio_summary' => filled($row['bio_summary'] ?? null) ? trim((string) $row['bio_summary']) : null,
                        'dm_for_price' => isset($row['dm_for_price']) ? (bool) $row['dm_for_price'] : null,
                        'sample_products' => is_array($row['sample_products'] ?? null) ? $row['sample_products'] : [],
                        'signal_note' => $row['signal_note'] ?? null,
                        'source_url' => $row['website_url'] ?? null,
                        'inline_score' => (!empty($row['draft_pitch']) && (!empty($row['grade']) || isset($row['score'])))
                            ? [
                                'grade' => in_array($row['grade'] ?? '', ['A', 'B', 'C'], true)
                                    ? $row['grade']
                                    : (((int) ($row['score'] ?? 75)) >= 80 ? 'A' : (((int) ($row['score'] ?? 75)) >= 60 ? 'B' : 'C')),
                                'score' => max(1, min(100, (int) ($row['score'] ?? 80))),
                                'reasoning' => (string) ($row['reasoning'] ?? ($row['signal_note'] ?? 'Social seller ICP match.')),
                                'draft_pitch' => (string) $row['draft_pitch'],
                                'wa_prefill_text' => (string) ($row['wa_prefill_text'] ?? "Hi {$tenant->name}! Saw your message about my social shop."),
                                'model' => $tenant->effectiveAiModelFast(),
                                'sandbox_mode' => false,
                            ]
                            : null,
                    ], $socialLeads);
                }
            } else {
                $engine = 'social_search';
                $candidates = $this->sandboxSocialCandidates($tenant, $niche, $city, $limit);
            }
        }

        // Engine 1: Google Places API (New) — best structured phone numbers & Place IDs
        $placesKey = $tenant->effectiveGooglePlacesKey();
        if ($sourceMode === 'auto' && filled($placesKey)) {
            $liveSearchAttempted = true;
            $places = $this->searchGooglePlaces($placesKey, $niche, $city, $limit);
            if (!empty($places)) {
                $engine = 'google_places';
                $candidates = $places;
            }
        }

        // Engine 2: Q4I Neural Engine Live Web Search (single-shot search + pitch)
        if ($sourceMode === 'auto' && empty($candidates) && $tenant->isGeminiLive()) {
            $liveSearchAttempted = true;
            $webLeads = $this->gemini->discoverLeadsWithWebSearch($tenant, $niche, $city, $limit);
            if (!empty($webLeads)) {
                $engine = 'live_web_search';
                $candidates = array_map(fn (array $row) => [
                    'place_id' => null,
                    'business_name' => trim((string) ($row['business_name'] ?? '')),
                    'contact_name' => trim((string) ($row['contact_name'] ?? '')) ?: null,
                    'phone' => filled($row['phone'] ?? null) ? $this->sender->normalizePhone((string) $row['phone']) : null,
                    'email' => filled($row['email'] ?? null) ? trim((string) $row['email']) : null,
                    'social_handle' => filled($row['social_handle'] ?? null) ? trim((string) $row['social_handle']) : null,
                    'website_url' => filled($row['website_url'] ?? null) ? trim((string) $row['website_url']) : null,
                    'city' => trim((string) ($row['city'] ?? $city)) ?: $city,
                    'source' => 'live_web_search',
                    'signal_note' => $row['signal_note'] ?? null,
                    'source_url' => $row['source_url'] ?? null,
                    'inline_score' => (!empty($row['draft_pitch']) && (!empty($row['grade']) || isset($row['score'])))
                        ? [
                            'grade' => in_array($row['grade'] ?? '', ['A', 'B', 'C'], true)
                                ? $row['grade']
                                : (((int) ($row['score'] ?? 75)) >= 80 ? 'A' : (((int) ($row['score'] ?? 75)) >= 60 ? 'B' : 'C')),
                            'score' => max(1, min(100, (int) ($row['score'] ?? 80))),
                            'reasoning' => (string) ($row['reasoning'] ?? ($row['signal_note'] ?? 'Live web search ICP match.')),
                            'draft_pitch' => (string) $row['draft_pitch'],
                            'wa_prefill_text' => (string) ($row['wa_prefill_text'] ?? "Hi {$tenant->name}! I'd love a live preview for " . ($row['business_name'] ?? 'my business') . '.'),
                            'model' => $tenant->effectiveAiModelFast(),
                            'sandbox_mode' => false,
                        ]
                        : null,
                ], $webLeads);
            }
        }

        // Prevent silent fake-lead pollution in live production if search timed out or returned empty
        if (empty($candidates) && $liveSearchAttempted) {
            $isSocial = $sourceMode === 'social';
            $engineKey = $isSocial ? 'social_search' : (filled($placesKey) ? 'google_places' : 'live_web_search');
            $engineName = $isSocial ? 'Instagram & TikTok' : (filled($placesKey) ? 'Google Places' : 'Live Web Search');
            $warning = $isSocial
                ? "Instagram & TikTok search timed out or returned no matches for \"{$niche}\" in {$city}. Try a smaller batch (5) or a more specific keyword/city."
                : "Live search timed out or returned no matches for \"{$niche}\" in {$city}. Try a smaller batch (5–10) or add a free-tier Google Places API key in Global Settings for instant 20-lead hunts.";

            Q4iSenderService::recordActivity(
                tenant: $tenant,
                category: 'discovery',
                title: "Lead Hunt Timed Out / Empty: {$niche} in {$city}",
                details: $warning,
                channel: $engineKey,
                status: 'warning',
                meta: ['niche' => $niche, 'region' => $city, 'limit' => $limit, 'source_mode' => $sourceMode]
            );

            return [
                'engine' => $engineKey,
                'engine_label' => $engineName,
                'niche' => $niche,
                'city' => $city,
                'query' => "{$niche} · {$city}",
                'created' => 0,
                'auto_dispatched' => 0,
                'skipped_duplicates' => 0,
                'leads' => [],
                'warning' => $warning,
            ];
        }

        // Engine 3: Deterministic sandbox fallback ONLY when no live API keys exist
        if (empty($candidates)) {
            $engine = 'sandbox_signal';
            $candidates = $this->sandboxCandidates($tenant, $niche, $city, $limit);
        }

        $createdLeads = [];
        $skippedDuplicates = 0;
        $autoDispatched = 0;
        $inlineScored = [];
        $needsScoring = [];
        $sentToday = ApprovalItem::where('tenant_id', $tenant->id)
            ->where('status', 'approved')
            ->whereDate('approved_at', today())
            ->count();

        // Pass 1: deduplicate & insert discovered leads
        foreach ($candidates as $cand) {
            if (count($createdLeads) >= $limit) {
                break;
            }

            $bizName = trim((string) ($cand['business_name'] ?? ''));
            if ($bizName === '') {
                continue;
            }

            if ($this->isDuplicate($tenant, $cand)) {
                $skippedDuplicates++;
                continue;
            }

            $lead = Lead::create([
                'tenant_id' => $tenant->id,
                'name' => $cand['contact_name'] ?: $bizName,
                'business_name' => $bizName,
                'phone' => $cand['phone'] ?: null,
                'email' => $cand['email'] ?: null,
                'social_handle' => $cand['social_handle'] ?: null,
                'website_url' => $cand['website_url'] ?: null,
                'place_id' => $cand['place_id'] ?: null,
                'city' => $cand['city'] ?: $city,
                'source' => $cand['source'] ?: $engine,
                'stage' => 'discovered',
                'attribution_ref' => 'auto_hunt_' . now()->format('Ymd'),
                'metadata' => array_filter([
                    'niche' => $niche,
                    'region' => $city,
                    'engine' => $engine,
                    'social_platform' => $cand['social_platform'] ?? null,
                    'bio_summary' => $cand['bio_summary'] ?? null,
                    'dm_for_price' => $cand['dm_for_price'] ?? null,
                    'sample_products' => !empty($cand['sample_products']) ? $cand['sample_products'] : null,
                    'signal_note' => $cand['signal_note'] ?? null,
                    'source_url' => $cand['source_url'] ?? null,
                    'rating' => $cand['rating'] ?? null,
                    'reviews' => $cand['reviews'] ?? null,
                ], fn ($v) => $v !== null && $v !== ''),
            ]);

            if (!empty($cand['inline_score']) && is_array($cand['inline_score'])) {
                $inlineScored[$lead->id] = $cand['inline_score'];
            } else {
                $needsScoring[] = $lead;
            }

            $createdLeads[] = $lead;
        }

        // Single batched scoring call for all leads without inline scores (eliminates N+1 timeout!)
        $batchScored = !empty($needsScoring)
            ? $this->gemini->scoreAndDraftBatch($tenant, $needsScoring)
            : [];

        // Concurrent prefetch of public prospect websites when Proactive A/B Preview/Audit mode is active
        $strategy = $tenant->effectiveOutreachStrategy();
        $prefetchedSites = ($strategy !== 'standard' && !empty($createdLeads))
            ? $this->analyzer->prefetchWebsitesBatch($createdLeads)
            : [];

        // Pass 2: apply scores, build Track A Preview / Track B Audit asset, pick cold-safe channel, queue/dispatch
        $apifyUsed = 0;
        foreach ($createdLeads as $idx => $lead) {
            $scored = $inlineScored[$lead->id] ?? $batchScored[$lead->id];
            $handoffUrl = $this->whatsapp->buildHandoffUrl($tenant, $scored['wa_prefill_text']);

            $lead->update([
                'ai_grade' => $scored['grade'],
                'ai_score' => $scored['score'],
                'ai_reasoning' => $scored['reasoning'],
                'draft_pitch' => $scored['draft_pitch'],
                'wa_handoff_url' => $handoffUrl,
                'stage' => 'approval_pending',
            ]);

            $channel = $this->pickBestChannel($tenant, $lead);
            $shortWa = $this->sender->shortWaUrl($tenant);
            $asset = null;
            $fallbackUrl = $shortWa;
            $emailSubject = "Quick idea for {$lead->business_name}";
            $trackLabel = '';

            if ($strategy !== 'standard') {
                $elapsed = microtime(true) - $startedAt;
                $withinBudget = $elapsed < $budgetSeconds;
                $prefetchPayload = $prefetchedSites[$lead->id]
                    ?? ($withinBudget ? null : ['html' => null, 'status' => null, 'load_ms' => null, 'effective_url' => null, 'error' => 'budget_exceeded']);

                $allowApifyForLead = $sourceMode === 'social' && $apifyUsed < 3 && $elapsed < 34.0 && filled($tenant->effectiveApifyToken());
                if ($allowApifyForLead) {
                    $apifyUsed++;
                }

                $asset = $this->analyzer->buildAssetForLead($tenant, $lead, null, $prefetchPayload, false, null, true, $allowApifyForLead);
                $copy = $this->analyzer->buildOutreachCopy($tenant, $lead, $asset);
                $fallbackUrl = $asset->publicUrl();
                $emailSubject = $copy['email_subject'];
                $trackLabel = $asset->isAudit() ? '[Track B · Audit] ' : '[Track A · Preview] ';

                $draftBody = match ($channel) {
                    'email' => $copy['email_body'],
                    default => $copy['sms'],
                };
            } else {
                // Standard mode: 1-page GSM-7 SMS with short clickable URL; rich multi-paragraph copy for Email
                $draftBody = match ($channel) {
                    'sms' => $this->sender->formatSinglePageSms($scored['draft_pitch'], $shortWa, 155),
                    'email' => $this->gemini->generateEmailOutreachBody($tenant, $lead),
                    default => $scored['draft_pitch'] . "\n\nWhatsApp: {$shortWa}",
                };
            }

            $approvalStatus = 'pending';
            $approvedAt = null;
            $scheduledFor = null;

            if (
                $tenant->auto_dispatch_discovery
                && in_array($channel, ['sms', 'email'], true)
                && $sentToday < $tenant->daily_outbound_cap
            ) {
                if ($channel === 'sms' && filled($lead->phone)) {
                    $send = $this->sender->sendSms($tenant, $lead->phone, $draftBody, 'promotional', null, $fallbackUrl, true);
                    if (($send['status'] ?? '') === 'scheduled' && !empty($send['scheduled_for'])) {
                        $approvalStatus = 'scheduled';
                        $scheduledFor = $send['scheduled_for'];
                    } elseif ($send['ok'] ?? false) {
                        $approvalStatus = 'approved';
                        $approvedAt = now();
                        $sentToday++;
                        $autoDispatched++;
                    }
                } elseif ($channel === 'email' && filled($lead->email)) {
                    $send = $this->sender->sendEmail(
                        toEmail: $lead->email,
                        subject: $emailSubject,
                        body: $draftBody,
                        tenant: $tenant,
                        ctaUrl: $asset?->publicUrl(),
                        ctaLabel: $asset ? ($asset->isAudit() ? 'View Your Free Conversion Audit' : 'Preview Your Live Storefront') : null,
                        waUrl: $handoffUrl,
                        eyebrow: $asset ? ($asset->isAudit() ? 'Free Conversion Audit' : 'Dedicated Live Preview') : 'Q4I Outreach',
                        headline: $emailSubject
                    );
                    if ($send['ok'] ?? false) {
                        $approvalStatus = 'approved';
                        $approvedAt = now();
                        $sentToday++;
                        $autoDispatched++;
                    }
                }
            }

            ApprovalItem::create([
                'tenant_id' => $tenant->id,
                'lead_id' => $lead->id,
                'type' => 'outbound_pitch',
                'channel' => $channel,
                'title' => "{$trackLabel}Signal Hunt: {$lead->business_name} ({$lead->city})",
                'draft_content' => $draftBody,
                'status' => $approvalStatus,
                'scheduled_for' => $scheduledFor,
                'approved_at' => $approvedAt,
            ]);

            if ($approvalStatus === 'approved') {
                $lead->update([
                    'stage' => 'conversing',
                    'last_contacted_at' => now(),
                ]);
                if ($tenant->auto_followup_enabled) {
                    app(FollowupEngineService::class)->enrollLead($tenant, $lead);
                }
            }

            $createdLeads[$idx] = $lead->fresh();
        }

        $engineLabel = match ($engine) {
            'google_places' => 'Google Places',
            'live_web_search' => 'Live Web Search',
            'social_search' => 'Instagram & TikTok',
            default => 'Sandbox',
        };

        $dispatchNote = $autoDispatched > 0 ? ", auto-dispatched {$autoDispatched}" : '';

        Q4iSenderService::recordActivity(
            tenant: $tenant,
            category: 'discovery',
            title: "Lead Hunt ({$engineLabel}): {$niche} in {$city}",
            details: 'Created ' . count($createdLeads) . " new lead(s){$dispatchNote}, skipped {$skippedDuplicates} duplicate(s).",
            channel: $engine,
            status: 'success',
            meta: [
                'niche' => $niche,
                'city' => $city,
                'region' => $city,
                'engine' => $engine,
                'created' => count($createdLeads),
                'auto_dispatched' => $autoDispatched,
                'skipped_duplicates' => $skippedDuplicates,
            ]
        );

        return [
            'engine' => $engine,
            'engine_label' => $engineLabel,
            'niche' => $niche,
            'city' => $city,
            'query' => "{$niche} · {$city}",
            'created' => count($createdLeads),
            'auto_dispatched' => $autoDispatched,
            'skipped_duplicates' => $skippedDuplicates,
            'leads' => $createdLeads,
        ];
    }

    protected function searchGooglePlaces(string $apiKey, string $niche, string $region, int $limit): array
    {
        try {
            $response = Http::timeout(25)
                ->withHeaders([
                    'X-Goog-Api-Key' => $apiKey,
                    'X-Goog-FieldMask' => 'places.id,places.displayName,places.formattedAddress,places.internationalPhoneNumber,places.websiteUri,places.rating,places.userRatingCount,places.primaryTypeDisplayName',
                    'Content-Type' => 'application/json',
                ])
                ->post('https://places.googleapis.com/v1/places:searchText', [
                    'textQuery' => "{$niche} in {$region}",
                    'maxResultCount' => min(20, $limit),
                ]);

            if (!$response->successful()) {
                Log::warning('Google Places searchText non-2xx', [
                    'status' => $response->status(),
                    'body' => substr($response->body(), 0, 400),
                ]);

                return [];
            }

            $results = [];
            foreach (($response->json('places') ?? []) as $place) {
                $name = trim((string) ($place['displayName']['text'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $rawPhone = (string) ($place['internationalPhoneNumber'] ?? '');

                $results[] = [
                    'place_id' => $place['id'] ?? null,
                    'business_name' => $name,
                    'contact_name' => null,
                    'phone' => $rawPhone !== '' ? $this->sender->normalizePhone($rawPhone) : null,
                    'email' => null,
                    'social_handle' => null,
                    'website_url' => $place['websiteUri'] ?? null,
                    'city' => $region,
                    'source' => 'google_places',
                    'signal_note' => trim((string) ($place['primaryTypeDisplayName']['text'] ?? $niche) . ' · ' . ($place['formattedAddress'] ?? '')),
                    'rating' => $place['rating'] ?? null,
                    'reviews' => $place['userRatingCount'] ?? null,
                ];
            }

            return $results;
        } catch (Throwable $e) {
            Log::warning('Google Places discovery exception', ['error' => $e->getMessage()]);

            return [];
        }
    }

    protected function isDuplicate(Tenant $tenant, array $cand): bool
    {
        if (!empty($cand['place_id'])) {
            if (Lead::where('tenant_id', $tenant->id)->where('place_id', $cand['place_id'])->exists()) {
                return true;
            }
        }

        if (!empty($cand['phone'])) {
            if (Lead::where('tenant_id', $tenant->id)->where('phone', $cand['phone'])->exists()) {
                return true;
            }
        }

        if (!empty($cand['social_handle'])) {
            if (Lead::where('tenant_id', $tenant->id)->where('social_handle', $cand['social_handle'])->exists()) {
                return true;
            }
        }

        $nameLower = mb_strtolower(trim((string) ($cand['business_name'] ?? '')));
        if ($nameLower !== '') {
            return Lead::where('tenant_id', $tenant->id)
                ->whereRaw('LOWER(business_name) = ?', [$nameLower])
                ->exists();
        }

        return false;
    }

    /**
     * Smart Cold-Channel Routing:
     * Only route to WhatsApp directly when the lead has an open 24h Meta conversation window.
     * Cold leads start on SMS or Email (both include wa.me handoff link to open WhatsApp).
     */
    protected function pickBestChannel(Tenant $tenant, Lead $lead): string
    {
        if ($lead->hasOpenWhatsAppWindow() && filled($lead->phone) && $tenant->isWhatsAppLive()) {
            return 'whatsapp';
        }
        if (filled($lead->phone) && $tenant->isSenderLive()) {
            return 'sms';
        }
        if (filled($lead->email)) {
            return 'email';
        }
        if (filled($lead->phone)) {
            return 'sms';
        }

        return 'instagram_dm';
    }

    protected function sandboxCandidates(Tenant $tenant, string $niche, string $region, int $count): array
    {
        $basePool = $tenant->slug === 'eventio'
            ? [
                ['Island Rooftop Sundowner', 'Kunle Adewale'],
                ['Creators Fest Live', 'Ngozi Obi'],
                ['Groove Night Series', 'Damilola Femi'],
                ['Tech & Founders Summit', 'Seyi Balogun'],
                ['Comedy Unplugged', 'Uche Nnadi'],
                ['Afrobeat Brunch', 'Tomiwa Adeyemi'],
            ]
            : [
                ['Arewa Modest Wear', 'Hauwa Musa'],
                ['Gidi Watch Hub', 'Segun Peters'],
                ['Silk & Lace Studio', 'Chiamaka Ojo'],
                ['Glow Lab Skincare', 'Amaka Eze'],
                ['Urban Kicks Plug', 'Ibrahim Danjuma'],
                ['Velvet Wig Vault', 'Rukayat Bello'],
            ];

        $out = [];
        for ($i = 0; $i < $count; $i++) {
            [$biz, $contact] = $basePool[$i % count($basePool)];
            $suffix = $i >= count($basePool) ? ' #' . ($i + 1) : '';
            $cleanSlug = strtolower(preg_replace('/[^a-z0-9]/i', '', $biz));
            $out[] = [
                'place_id' => null,
                'business_name' => $biz . $suffix,
                'contact_name' => $contact,
                'phone' => '+234809900' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                'email' => null,
                'social_handle' => '@' . $cleanSlug . '_' . ($i + 1),
                'website_url' => null,
                'city' => $region,
                'source' => 'sandbox_signal',
                'signal_note' => "Active {$niche} signal in {$region}",
            ];
        }

        return $out;
    }

    protected function sandboxSocialCandidates(Tenant $tenant, string $niche, string $region, int $count): array
    {
        $pool = $tenant->slug === 'eventio'
            ? [
                ['Lagos Rave House', 'Kola', 'Instagram', true, []],
                ['Vibe Plug Events', 'Zara', 'TikTok', false, [['title' => 'Early Bird Pass', 'price' => 'NGN 10,000']]],
                ['Abuja Groove Plug', 'Sadiq', 'Instagram', true, []],
                ['Campus Fest NG', 'Tobi', 'TikTok', false, [['title' => 'Regular Ticket', 'price' => 'NGN 5,000']]],
            ]
            : [
                ['Luxe Hair Plug', 'Amaka', 'Instagram', false, [['title' => 'Bone Straight 24"', 'price' => 'NGN 95,000'], ['title' => 'HD Frontal Closure', 'price' => 'NGN 45,000']]],
                ['Gidi Sneaker Drop', 'Seyi', 'TikTok', true, []],
                ['Glow Skin NG', 'Zainab', 'Instagram', false, [['title' => 'Vitamin C Serum', 'price' => 'NGN 18,500']]],
                ['Abuja Thrift Hub', 'Hauwa', 'TikTok', true, []],
            ];

        $out = [];
        for ($i = 0; $i < $count; $i++) {
            [$biz, $contact, $platform, $dmOnly, $products] = $pool[$i % count($pool)];
            $suffix = $i >= count($pool) ? ' #' . ($i + 1) : '';
            $slug = strtolower(preg_replace('/[^a-z0-9]/i', '', $biz));
            $out[] = [
                'place_id' => null,
                'business_name' => $biz . $suffix,
                'contact_name' => $contact,
                'phone' => '+234808800' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                'email' => null,
                'social_handle' => '@' . $slug . ($i + 1),
                'social_platform' => $platform,
                'website_url' => null,
                'city' => $region,
                'source' => 'social_search',
                'bio_summary' => $dmOnly
                    ? "Active {$niche} seller on {$platform} in {$region}. Bio says DM / WhatsApp for price."
                    : "Active {$niche} storefront on {$platform} in {$region} with public product prices.",
                'dm_for_price' => $dmOnly,
                'sample_products' => $products,
                'signal_note' => "{$platform} {$niche} seller in {$region}",
            ];
        }

        return $out;
    }
}
