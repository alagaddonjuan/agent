<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\FollowupEngineService;
use Illuminate\Console\Command;

class RunFollowupsCommand extends Command
{
    protected $signature = 'q4i:run-followups {--tenant= : Optional workspace slug}';
    protected $description = 'Process due +2h / +24h / +72h follow-up sequence steps respecting opt-outs, replies, and WAT promo window.';

    public function handle(FollowupEngineService $engine): int
    {
        $slug = $this->option('tenant');
        $tenant = $slug ? Tenant::where('slug', $slug)->first() : null;

        if ($slug && !$tenant) {
            $this->error("Workspace '{$slug}' not found.");

            return self::FAILURE;
        }

        $stats = $engine->processDueFollowups($tenant);
        $this->info(
            "Processed {$stats['processed']} due step(s): {$stats['sent']} sent, {$stats['queued']} queued, {$stats['deferred_wat']} deferred to WAT window, {$stats['cancelled']} cancelled."
        );

        return self::SUCCESS;
    }
}
