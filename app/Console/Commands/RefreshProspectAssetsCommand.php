<?php

namespace App\Console\Commands;

use App\Models\ProspectAsset;
use App\Services\ProspectAnalyzerService;
use Illuminate\Console\Command;

class RefreshProspectAssetsCommand extends Command
{
    protected $signature = 'q4i:refresh-assets
        {--token= : Refresh a single ProspectAsset by its token}
        {--variant=store_preview : Filter by variant when refreshing multiple assets (use "all" for both)}';

    protected $description = 'Re-scrape live product photos and refresh existing ProspectAsset previews in-place (preserving /p/ and /a/ URLs).';

    public function handle(ProspectAnalyzerService $analyzer): int
    {
        $query = ProspectAsset::with(['tenant', 'lead'])->orderBy('id');

        if ($token = trim((string) $this->option('token'))) {
            $query->where(fn ($q) => $q->where('token', $token)->orWhere('slug', $token));
        } else {
            $variant = trim((string) $this->option('variant'));
            if ($variant !== '' && $variant !== 'all') {
                $query->where('variant', $variant);
            }
        }

        $assets = $query->get();
        if ($assets->isEmpty()) {
            $this->warn('No matching prospect assets found.');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($assets as $asset) {
            if (!$asset->tenant || !$asset->lead) {
                continue;
            }

            $updated = $analyzer->buildAssetForLead(
                $asset->tenant,
                $asset->lead,
                $asset->variant,
                null,
                true,
                $asset
            );

            $products = $updated->findings['products'] ?? [];
            $photosCount = count(array_filter(array_column($products, 'image')));
            $rows[] = [
                $updated->token,
                $asset->lead->business_name ?: $asset->lead->name,
                $updated->source_platform ?: 'Unknown',
                count($products),
                $photosCount,
                $updated->publicUrl(),
            ];
        }

        $this->table(['Token', 'Business', 'Platform', 'Products', 'Photos', 'URL'], $rows);
        $this->info('Refreshed ' . count($rows) . ' prospect asset(s) in-place.');

        return self::SUCCESS;
    }
}
