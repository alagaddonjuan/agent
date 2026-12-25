<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\LeadDiscoveryService;
use Illuminate\Console\Command;

class DiscoverLeadsCommand extends Command
{
    protected $signature = 'q4i:discover-leads {--tenant= : Optional workspace slug} {--limit= : Optional override batch size (1-20)}';
    protected $description = 'Discover fresh regional SME & event organizer leads and queue scored outreach pitches.';

    public function handle(LeadDiscoveryService $discovery): int
    {
        $slug = $this->option('tenant');
        $rawLimit = $this->option('limit');

        $tenants = $slug
            ? Tenant::where('slug', $slug)->get()
            : Tenant::where('status', 'live')->where('auto_discovery_enabled', true)->get();

        if ($tenants->isEmpty()) {
            $this->info('No eligible live workspaces enabled for auto-discovery.');

            return self::SUCCESS;
        }

        foreach ($tenants as $tenant) {
            $limit = filled($rawLimit)
                ? max(1, min(20, (int) $rawLimit))
                : $tenant->effectiveDiscoveryBatchSize();

            $res = $discovery->discoverForTenant($tenant, null, null, $limit);
            $this->info("[{$tenant->slug}] {$res['engine_label']} ({$res['query']}): created {$res['created']}, auto-dispatched {$res['auto_dispatched']}, skipped {$res['skipped_duplicates']} duplicate(s).");
        }

        return self::SUCCESS;
    }
}
