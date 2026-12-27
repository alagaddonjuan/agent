<?php

namespace App\Http\Controllers;

use App\Models\ProspectAsset;
use App\Services\Q4iSenderService;
use App\Services\WhatsAppCloudService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ProspectAssetController extends Controller
{
    public function showPreview(string $token): View
    {
        $asset = ProspectAsset::with(['tenant', 'lead'])
            ->where('token', $token)
            ->firstOrFail();

        $this->recordView($asset, 'Store Preview');

        return view('public.store-preview', [
            'asset' => $asset,
            'tenant' => $asset->tenant,
            'lead' => $asset->lead,
            'findings' => $asset->findings ?? [],
        ]);
    }

    public function showAudit(string $token): View
    {
        $asset = ProspectAsset::with(['tenant', 'lead'])
            ->where('token', $token)
            ->firstOrFail();

        $this->recordView($asset, 'Conversion & Tech Audit');

        return view('public.tech-audit', [
            'asset' => $asset,
            'tenant' => $asset->tenant,
            'lead' => $asset->lead,
            'findings' => $asset->findings ?? [],
        ]);
    }

    public function trackClick(string $token, string $action, WhatsAppCloudService $whatsapp): RedirectResponse
    {
        $asset = ProspectAsset::with(['tenant', 'lead'])
            ->where('token', $token)
            ->firstOrFail();

        $asset->increment('cta_clicks_count');
        $asset->update(['last_viewed_at' => now()]);

        $tenant = $asset->tenant;
        $lead = $asset->lead;
        $biz = $lead->business_name ?: $lead->name;

        Q4iSenderService::recordActivity(
            tenant: $tenant,
            category: 'engagement',
            title: "Prospect Clicked CTA ({$action}): {$biz}",
            details: 'Track: ' . ($asset->isAudit() ? 'Tech Audit' : 'Store Preview') . " (/". ($asset->isAudit() ? 'a' : 'p') . "/{$asset->token})",
            leadId: $lead->id,
            channel: 'web_asset',
            status: 'success',
            meta: ['token' => $asset->token, 'variant' => $asset->variant, 'action' => $action]
        );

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

    protected function recordView(ProspectAsset $asset, string $label): void
    {
        $isFirst = $asset->first_viewed_at === null;
        $asset->increment('views_count');
        $asset->update([
            'first_viewed_at' => $asset->first_viewed_at ?: now(),
            'last_viewed_at' => now(),
        ]);

        if ($isFirst) {
            $biz = $asset->lead->business_name ?: $asset->lead->name;
            Q4iSenderService::recordActivity(
                tenant: $asset->tenant,
                category: 'engagement',
                title: "Prospect Opened {$label}: {$biz}",
                details: 'First visit recorded on ' . $asset->publicUrl(),
                leadId: $asset->lead_id,
                channel: 'web_asset',
                status: 'success',
                meta: ['token' => $asset->token, 'variant' => $asset->variant]
            );
        }
    }
}
