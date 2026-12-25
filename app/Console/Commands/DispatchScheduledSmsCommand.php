<?php

namespace App\Console\Commands;

use App\Models\ApprovalItem;
use App\Services\Q4iSenderService;
use Illuminate\Console\Command;

class DispatchScheduledSmsCommand extends Command
{
    protected $signature = 'q4i:dispatch-scheduled-sms';
    protected $description = "Dispatch queued promotional SMS held for Africa's Talking 8:00 AM – 8:00 PM Africa/Lagos window.";

    public function handle(Q4iSenderService $sender): int
    {
        if (!$sender->isPromoWindowOpen()) {
            $this->info('Promotional SMS window (08:00–20:00 WAT) is currently closed. Waiting for 08:05 WAT.');

            return self::SUCCESS;
        }

        $items = ApprovalItem::with(['tenant', 'lead'])
            ->where('status', 'scheduled')
            ->where(function ($q) {
                $q->whereNull('scheduled_for')->orWhere('scheduled_for', '<=', now());
            })
            ->get();

        if ($items->isEmpty()) {
            $this->info('No scheduled promotional SMS ready to send.');

            return self::SUCCESS;
        }

        $sent = 0;
        foreach ($items as $item) {
            if (!$item->tenant || !$item->lead?->phone) {
                continue;
            }
            $result = $sender->sendSms($item->tenant, $item->lead->phone, $item->draft_content, 'promotional');
            if ($result['ok'] && $result['status'] !== 'scheduled') {
                $item->update([
                    'status' => 'approved',
                    'approved_at' => now(),
                ]);
                $item->lead->update([
                    'last_contacted_at' => now(),
                    'stage' => $item->lead->stage === 'paid' ? 'paid' : 'conversing',
                ]);
                Q4iSenderService::recordActivity(
                    tenant: $item->tenant,
                    category: 'approval',
                    title: "Dispatched Scheduled SMS: {$item->title}",
                    details: 'Sent inside 8AM–8PM WAT promotional window (' . ($result['status'] ?? 'sent') . ').',
                    leadId: $item->lead_id,
                    channel: 'sms',
                    status: 'success'
                );
                $sent++;
            }
        }

        $this->info("Dispatched {$sent} scheduled promotional SMS item(s).");

        return self::SUCCESS;
    }
}
