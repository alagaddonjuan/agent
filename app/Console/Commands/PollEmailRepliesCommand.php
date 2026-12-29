<?php

namespace App\Console\Commands;

use App\Services\EmailReplyPollerService;
use Illuminate\Console\Command;

class PollEmailRepliesCommand extends Command
{
    protected $signature = 'q4i:poll-email-replies {--limit=20 : Maximum unread emails to process per run}';

    protected $description = 'Poll the configured IMAP inbox for prospect email replies and auto-respond via Q4I Closer.';

    public function handle(EmailReplyPollerService $poller): int
    {
        $stats = $poller->poll((int) $this->option('limit'));

        if (!$stats['ok']) {
            $this->warn('Email reply poll skipped/failed: ' . ($stats['error'] ?? 'unknown error'));

            return self::SUCCESS;
        }

        $this->info("Checked {$stats['checked']} unread email(s): {$stats['matched']} matched lead(s), {$stats['replied']} AI reply(ies) sent, {$stats['ignored']} ignored.");

        return self::SUCCESS;
    }
}
