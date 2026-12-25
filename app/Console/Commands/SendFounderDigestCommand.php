<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Q4iSenderService;
use App\Services\WhatsAppCloudService;
use Illuminate\Console\Command;

class SendFounderDigestCommand extends Command
{
    protected $signature = 'q4i:founder-digest {--tenant= : Optional tenant slug}';
    protected $description = 'Send the daily Q4I Growth progress digest to configured founder alert contacts.';

    public function handle(Q4iSenderService $sender, WhatsAppCloudService $whatsapp): int
    {
        $slug = $this->option('tenant');
        $query = Tenant::where('status', '!=', 'paused');
        if ($slug) {
            $query->where('slug', $slug);
        }

        $tenants = $query->get();
        if ($tenants->isEmpty()) {
            $this->warn('No active workspaces found.');

            return self::SUCCESS;
        }

        foreach ($tenants as $tenant) {
            $result = $sender->sendFounderDigest($tenant, $whatsapp);
            $this->info("[{$tenant->slug}] Digest dispatched via: " . implode(', ', $result['channels']));
        }

        return self::SUCCESS;
    }
}
