<?php

namespace App\Http\Controllers;

use App\Models\ProspectAsset;
use App\Services\Q4iSenderService;
use App\Services\WhatsAppCloudService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProspectAssetController extends Controller
{
    public function showPreview(Request $request, string $token): View
    {
        $asset = ProspectAsset::findByIdentifier($token);

        $check = $this->isInternalOrBotVisit($request);
        if (!$check['skip']) {
            $this->recordView($request, $asset, 'Store Preview');
        }

        return view('public.store-preview', [
            'asset' => $asset,
            'tenant' => $asset->tenant,
            'lead' => $asset->lead,
            'findings' => $asset->findings ?? [],
            'isTeamPreview' => in_array($check['reason'], ['admin', 'preview_flag'], true),
        ]);
    }

    public function showAudit(Request $request, string $token): View
    {
        $asset = ProspectAsset::findByIdentifier($token);

        $check = $this->isInternalOrBotVisit($request);
        if (!$check['skip']) {
            $this->recordView($request, $asset, 'Conversion & Tech Audit');
        }

        return view('public.tech-audit', [
            'asset' => $asset,
            'tenant' => $asset->tenant,
            'lead' => $asset->lead,
            'findings' => $asset->findings ?? [],
            'isTeamPreview' => in_array($check['reason'], ['admin', 'preview_flag'], true),
        ]);
    }

    public function servePreviewMedia(string $folder, string $file): StreamedResponse
    {
        $path = "previews/{$folder}/{$file}";
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, null, [
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }

    public function trackClick(Request $request, string $token, string $action, WhatsAppCloudService $whatsapp): RedirectResponse
    {
        $asset = ProspectAsset::findByIdentifier($token);

        $tenant = $asset->tenant;
        $lead = $asset->lead;
        $biz = $lead->business_name ?: $lead->name;

        $check = $this->isInternalOrBotVisit($request);
        if (!$check['skip']) {
            $visitor = $this->extractVisitorProfile($request);
            $contact = $lead->phone ?: ($lead->email ?: ($lead->social_handle ?: 'direct link'));

            $asset->increment('cta_clicks_count');
            $findings = $asset->findings ?? [];
            $findings['last_visitor'] = array_merge($visitor, ['seen_at' => now()->toIso8601String()]);
            $asset->update([
                'last_viewed_at' => now(),
                'findings' => $findings,
            ]);

            Q4iSenderService::recordActivity(
                tenant: $tenant,
                category: 'engagement',
                title: "Prospect Clicked CTA ({$action}): {$biz}",
                details: "Real prospect ({$contact}) via {$visitor['device']} · {$visitor['browser']} · {$visitor['source']} · IP {$visitor['ip']} · /" . ($asset->isAudit() ? 'a' : 'p') . "/{$asset->token}",
                leadId: $lead->id,
                channel: 'web_asset',
                status: 'success',
                meta: [
                    'token' => $asset->token,
                    'variant' => $asset->variant,
                    'action' => $action,
                    'viewer_type' => 'prospect',
                    'visitor' => $visitor,
                ]
            );
        }

        if ($action === 'whatsapp') {
            $prefill = $asset->isAudit()
                ? "Hi {$tenant->name}! I reviewed my conversion audit for {$biz} ({$asset->publicUrl()}) and want help fixing the gaps."
                : "Hi {$tenant->name}! I saw the free preview page you built for {$biz} ({$asset->publicUrl()}) and want to claim it.";

            return redirect()->away($whatsapp->buildHandoffUrl($tenant, $prefill));
        }

        $onboarding = (string) ($tenant->product_brain['onboarding_url'] ?? $tenant->product_url);
        $sep = str_contains($onboarding, '?') ? '&' : '?';

        return redirect()->away($onboarding . $sep . 'ref=q4i_' . $asset->token);
    }

    /**
     * Skip internal team/admin opens, explicit ?preview=1 checks, and link-preview bots.
     *
     * @return array{skip: bool, reason: ?string}
     */
    protected function isInternalOrBotVisit(Request $request): array
    {
        if (auth()->check()) {
            return ['skip' => true, 'reason' => 'admin'];
        }

        if ($request->boolean('preview')) {
            return ['skip' => true, 'reason' => 'preview_flag'];
        }

        $ua = strtolower((string) $request->userAgent());
        if ($ua !== '') {
            // WhatsApp preview fetchers omit "Mozilla/"; allow real WhatsApp in-app browsers if they carry Mozilla/
            if (str_contains($ua, 'whatsapp') && !str_contains($ua, 'mozilla/')) {
                return ['skip' => true, 'reason' => 'bot'];
            }

            $botTokens = [
                'facebookexternalhit',
                'facebot',
                'slackbot',
                'telegrambot',
                'twitterbot',
                'linkedinbot',
                'discordbot',
                'googlebot',
                'bingbot',
                'applebot',
                'headlesschrome',
                'crawler',
                'spider',
                'preview',
            ];

            foreach ($botTokens as $token) {
                if (str_contains($ua, $token)) {
                    return ['skip' => true, 'reason' => 'bot'];
                }
            }

            if (preg_match('/\bbot\b/', $ua) === 1) {
                return ['skip' => true, 'reason' => 'bot'];
            }
        }

        return ['skip' => false, 'reason' => null];
    }

    /**
     * Extract human-readable device, browser/app, source, and IP telemetry for a real prospect visit.
     *
     * @return array{device: string, browser: string, source: string, ip: string}
     */
    protected function extractVisitorProfile(Request $request): array
    {
        $ua = (string) $request->userAgent();
        $uaLower = strtolower($ua);

        $device = match (true) {
            str_contains($uaLower, 'iphone') => 'iPhone (iOS)',
            str_contains($uaLower, 'ipad') => 'iPad (iOS)',
            str_contains($uaLower, 'android') => 'Android Mobile',
            str_contains($uaLower, 'windows') => 'Windows Desktop',
            str_contains($uaLower, 'macintosh') || str_contains($uaLower, 'mac os x') => 'Mac Desktop',
            str_contains($uaLower, 'linux') => 'Linux Desktop',
            default => 'Web Device',
        };

        $browser = match (true) {
            str_contains($uaLower, 'whatsapp') => 'WhatsApp In-App',
            str_contains($uaLower, 'instagram') => 'Instagram In-App',
            str_contains($uaLower, 'fban') || str_contains($uaLower, 'fbav') => 'Facebook In-App',
            str_contains($uaLower, 'edg/') || str_contains($uaLower, 'edga/') => 'Edge',
            str_contains($uaLower, 'chrome/') || str_contains($uaLower, 'crios/') => 'Chrome',
            str_contains($uaLower, 'firefox/') || str_contains($uaLower, 'fxios/') => 'Firefox',
            str_contains($uaLower, 'safari/') && !str_contains($uaLower, 'chrome/') => 'Safari',
            default => 'Browser',
        };

        $utm = strtolower(trim((string) $request->query('utm_source', '')));
        $referer = strtolower(trim((string) $request->headers->get('referer', '')));
        $source = match (true) {
            str_contains($utm, 'whatsapp') || str_contains($referer, 'whatsapp') || str_contains($uaLower, 'whatsapp') => 'WhatsApp',
            str_contains($utm, 'instagram') || str_contains($referer, 'instagram') || str_contains($uaLower, 'instagram') => 'Instagram',
            str_contains($utm, 'facebook') || str_contains($referer, 'facebook') || str_contains($uaLower, 'fban') => 'Facebook',
            str_contains($utm, 'email') || str_contains($referer, 'mail.') || str_contains($referer, 'gmail') => 'Email',
            $referer !== '' && ($host = parse_url($referer, PHP_URL_HOST)) => (string) $host,
            default => 'Direct / SMS',
        };

        $ip = (string) ($request->ip() ?: 'unknown');
        $country = strtoupper(trim((string) $request->header('CF-IPCountry', '')));
        if ($country !== '' && $country !== 'XX') {
            $ip .= " ({$country})";
        }

        return [
            'device' => $device,
            'browser' => $browser,
            'source' => $source,
            'ip' => $ip,
        ];
    }

    protected function recordView(Request $request, ProspectAsset $asset, string $label): bool
    {
        $visitor = $this->extractVisitorProfile($request);
        $isFirst = $asset->first_viewed_at === null;
        $isReturning = !$isFirst && $asset->last_viewed_at && $asset->last_viewed_at->diffInMinutes(now()) >= 30;

        $asset->increment('views_count');
        $findings = $asset->findings ?? [];
        $findings['last_visitor'] = array_merge($visitor, ['seen_at' => now()->toIso8601String()]);

        $asset->update([
            'first_viewed_at' => $asset->first_viewed_at ?: now(),
            'last_viewed_at' => now(),
            'findings' => $findings,
        ]);

        if ($isFirst || $isReturning) {
            $lead = $asset->lead;
            $biz = $lead->business_name ?: $lead->name;
            $contact = $lead->phone ?: ($lead->email ?: ($lead->social_handle ?: 'direct link'));
            $titlePrefix = $isFirst ? 'Prospect Opened' : 'Returning Prospect Viewed';

            Q4iSenderService::recordActivity(
                tenant: $asset->tenant,
                category: 'engagement',
                title: "{$titlePrefix} {$label}: {$biz}",
                details: "Real prospect ({$contact}) via {$visitor['device']} · {$visitor['browser']} · {$visitor['source']} · IP {$visitor['ip']}",
                leadId: $asset->lead_id,
                channel: 'web_asset',
                status: 'success',
                meta: [
                    'token' => $asset->token,
                    'variant' => $asset->variant,
                    'viewer_type' => 'prospect',
                    'visitor' => $visitor,
                ]
            );
        }

        return true;
    }
}
