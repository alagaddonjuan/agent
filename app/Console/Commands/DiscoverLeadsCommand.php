<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\LeadDiscoveryService;
use Illuminate\Console\Command;

class DiscoverLeadsCommand extends Command
{
    protected $signature = 'q4i:discover-leads {--tenant= : Optional workspace slug} {--limit=5 : Max leads per workspace}';
    protected $description = 'Discover fresh Nigerian SME & event organizer leads and queue scored outreach pitches.';

    public function handle(LeadDiscoveryService $discovery): int
    {
        $slug = $this->option('tenant');
        $limit = max(1, min(10, (int) $this->option('limit')));

        $tenants = $slug
            ? Tenant::where('slug', $slug)->get()
            : Tenant::where('status', 'live')->where('auto_discovery_enabled', true)->get();

        if ($tenants->isEmpty()) {
            $this->info('No eligible live workspaces enabled for auto-discovery.');

            return self::SUCCESS;
        }

        foreach ($tenants as $tenant) {
            $res = $discovery->discoverForTenant($tenant, null, null, $limit);
            $this->info("[{$tenant->slug}] {$res['engine_label']} ({$res['query']}): created {$res['created']}, skipped {$res['skipped_duplicates']} duplicate(s).");
        }

        return self::SUCCESS;
    }
}
