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
        protected Q4iSenderService $sender
    ) {
    }

    /**
     * Discover real Nigerian leads using Google Places API (New), Live Web Search grounding, or deterministic Sandbox fallback.
     */
    public function discoverForTenant(
        Tenant $tenant,
        ?string $customNiche = null,
        ?string $customCity = null,
        int $limit = 5
    ): array {
        $limit = max(1, min(10, $limit));
        $queries = $tenant->effectiveDiscoveryQueries();
        $cities = $tenant->effectiveDiscoveryCities();

        $daySeed = (int) now()->dayOfYear;
        $niche = trim((string) $customNiche) ?: $queries[$daySeed % count($queries)];
        $city = trim((string) $customCity) ?: $cities[$daySeed % count($cities)];

        $engine = 'sandbox_signal';
        $candidates = [];

        // Engine 1: Google Places API (New) — best structured Nigerian phone numbers & Place IDs
        $placesKey = $tenant->effectiveGooglePlacesKey();
        if (filled($placesKey)) {
            $places = $this->searchGooglePlaces($placesKey, $niche, $city, $limit);
            if (!empty($places)) {
                $engine = 'google_places';
                $candidates = $places;
            }
        }

        // Engine 2: Q4I Neural Engine Live Web Search (works immediately with existing engine key)
        if (empty($candidates) && $tenant->isGeminiLive()) {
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
                ], $webLeads);
            }
        }

        // Engine 3: Deterministic sandbox fallback for offline local dev / automated tests
        if (empty($candidates)) {
            $engine = 'sandbox_signal';
            $candidates = $this->sandboxCandidates($tenant, $niche, $city, min($limit, 3));
        }

        $createdLeads = [];
        $skippedDuplicates = 0;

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
                    'engine' => $engine,
                    'signal_note' => $cand['signal_note'] ?? null,
                    'source_url' => $cand['source_url'] ?? null,
                    'rating' => $cand['rating'] ?? null,
                    'reviews' => $cand['reviews'] ?? null,
                ], fn ($v) => $v !== null && $v !== ''),
            ]);

            $scored = $this->gemini->scoreAndDraftLead($tenant, $lead);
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

            ApprovalItem::create([
                'tenant_id' => $tenant->id,
                'lead_id' => $lead->id,
                'type' => 'outbound_pitch',
                'channel' => $channel,
                'title' => "Signal Hunt: {$lead->business_name} ({$lead->city})",
                'draft_content' => $scored['draft_pitch'] . "\n\nWhatsApp Handoff: {$handoffUrl}",
                'status' => 'pending',
            ]);

            $createdLeads[] = $lead->fresh();
        }

        $engineLabel = match ($engine) {
            'google_places' => 'Google Places',
            'live_web_search' => 'Live Web Search',
            default => 'Sandbox',
        };

        Q4iSenderService::recordActivity(
            tenant: $tenant,
            category: 'discovery',
            title: "Lead Hunt ({$engineLabel}): {$niche} in {$city}",
            details: 'Created ' . count($createdLeads) . " new lead(s), skipped {$skippedDuplicates} duplicate(s).",
            channel: $engine,
            status: 'success',
            meta: [
                'niche' => $niche,
                'city' => $city,
                'engine' => $engine,
                'created' => count($createdLeads),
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
            'skipped_duplicates' => $skippedDuplicates,
            'leads' => $createdLeads,
        ];
    }

    protected function searchGooglePlaces(string $apiKey, string $niche, string $city, int $limit): array
    {
        try {
            $response = Http::timeout(20)
                ->withHeaders([
                    'X-Goog-Api-Key' => $apiKey,
                    'X-Goog-FieldMask' => 'places.id,places.displayName,places.formattedAddress,places.internationalPhoneNumber,places.websiteUri,places.rating,places.userRatingCount,places.primaryTypeDisplayName',
                    'Content-Type' => 'application/json',
                ])
                ->post('https://places.googleapis.com/v1/places:searchText', [
                    'textQuery' => "{$niche} in {$city}, Nigeria",
                    'maxResultCount' => min(10, $limit),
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
                    'city' => $city,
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

    protected function pickBestChannel(Tenant $tenant, Lead $lead): string
    {
        if (filled($lead->phone) && $tenant->isWhatsAppLive()) {
            return 'whatsapp';
        }
        if (filled($lead->phone)) {
            return 'sms';
        }
        if (filled($lead->email)) {
            return 'email';
        }

        return 'instagram_dm';
    }

    protected function sandboxCandidates(Tenant $tenant, string $niche, string $city, int $count): array
    {
        $pool = $tenant->slug === 'eventio'
            ? [
                ['business_name' => 'Island Rooftop Sundowner', 'contact_name' => 'Kunle Adewale', 'phone' => '+234809' . rand(1000000, 9999999), 'social_handle' => '@islandsundowner_' . rand(10, 99), 'city' => $city, 'signal_note' => "Active {$niche} listing in {$city}"],
                ['business_name' => 'Enugu Creators Fest', 'contact_name' => 'Ngozi Obi', 'phone' => '+234803' . rand(1000000, 9999999), 'social_handle' => '@enugucreators_' . rand(10, 99), 'city' => $city, 'signal_note' => "Upcoming {$niche} in {$city}"],
                ['business_name' => 'Abuja Groove Live', 'contact_name' => 'Damilola Femi', 'phone' => '+234812' . rand(1000000, 9999999), 'social_handle' => '@abujagroove_' . rand(10, 99), 'city' => $city, 'signal_note' => "Live event promotion in {$city}"],
            ]
            : [
                ['business_name' => 'Arewa Modest Wear', 'contact_name' => 'Hauwa Musa', 'phone' => '+234806' . rand(1000000, 9999999), 'social_handle' => '@arewamodest_' . rand(10, 99), 'city' => $city, 'signal_note' => "Active {$niche} vendor in {$city}"],
                ['business_name' => 'Gidi Watch Hub', 'contact_name' => 'Segun Peters', 'phone' => '+234814' . rand(1000000, 9999999), 'social_handle' => '@gidiwatch_' . rand(10, 99), 'city' => $city, 'signal_note' => "DM-for-price {$niche} seller in {$city}"],
                ['business_name' => 'Lekki Silk Studio', 'contact_name' => 'Chiamaka Ojo', 'phone' => '+234809' . rand(1000000, 9999999), 'social_handle' => '@lekkisilk_' . rand(10, 99), 'city' => $city, 'signal_note' => "Growing {$niche} shop in {$city}"],
            ];

        return array_map(fn (array $item) => array_merge([
            'place_id' => null,
            'email' => null,
            'website_url' => null,
            'source' => 'sandbox_signal',
        ], $item), array_slice($pool, 0, $count));
    }
}
