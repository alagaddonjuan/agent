<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\Message;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Log;
use Throwable;

class EmailReplyPollerService
{
    public function __construct(
        protected CloserOrchestratorService $orchestrator
    ) {
    }

    public function isConfigured(?PlatformSetting $settings = null): bool
    {
        $settings = $settings ?: PlatformSetting::current();

        return filled($settings->imap_host)
            && filled($settings->imap_username)
            && filled($settings->imap_password);
    }

    /**
     * Strip quoted previous thread lines, signatures, and HTML tags from an inbound email reply.
     */
    public function stripQuotedReply(string $rawBody): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $rawBody);

        // Decode quoted-printable remnants
        if (str_contains($text, '=3D') || str_contains($text, "=\n")) {
            $text = quoted_printable_decode($text);
        }

        // Convert basic HTML block endings before stripping tags
        if (str_contains(strtolower($text), '<br') || str_contains(strtolower($text), '<p') || str_contains(strtolower($text), '<div')) {
            $text = preg_replace('/<\s*(?:br|\/p|\/div)\s*\/?>/i', "\n", $text) ?? $text;
            $text = strip_tags($text);
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $cleanLines = [];
        foreach (explode("\n", $text) as $line) {
            $trimmed = trim($line);

            // Common quote & original-message markers
            if (preg_match('/^on\s.+wrote:\s*$/i', $trimmed)) {
                break;
            }
            if (preg_match('/^-{3,}\s*original message\s*-{3,}$/i', $trimmed)) {
                break;
            }
            if (preg_match('/^from:\s+.+@/i', $trimmed) && !empty($cleanLines)) {
                break;
            }
            if ($trimmed === '--' || $trimmed === '—') {
                break;
            }
            if (str_starts_with($trimmed, '>')) {
                continue;
            }

            $cleanLines[] = $line;
        }

        $cleaned = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $cleanLines)) ?? '');

        return mb_substr($cleaned, 0, 2000);
    }

    /**
     * Ignore bounce reports, automated notifications, and emails sent from our own mailbox.
     */
    public function isAutoBounceOrSelf(string $fromEmail, string $subject, ?string $ownUsername = null): bool
    {
        $from = strtolower(trim($fromEmail));
        $subj = strtolower(trim($subject));

        if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return true;
        }
        if ($ownUsername && $from === strtolower(trim($ownUsername))) {
            return true;
        }

        foreach (['mailer-daemon', 'postmaster', 'noreply', 'no-reply', 'bounce', 'notifications@', 'do-not-reply'] as $token) {
            if (str_contains($from, $token)) {
                return true;
            }
        }

        foreach (['undeliverable', 'delivery status notification', 'mail delivery failed', 'out of office', 'automatic reply'] as $subjToken) {
            if (str_contains($subj, $subjToken)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Match an inbound email message to a lead, deduplicate by Message-ID, and hand off to CloserOrchestratorService.
     *
     * @param  array{from_email: string, from_name?: ?string, subject?: ?string, body: string, message_id?: ?string}  $msg
     * @return array{status: string, reason?: string, lead_id?: int, conversation_id?: int}
     */
    public function processInboundEmail(array $msg, bool $autoReply = true): array
    {
        $settings = PlatformSetting::current();
        $fromEmail = strtolower(trim((string) ($msg['from_email'] ?? '')));
        $subject = trim((string) ($msg['subject'] ?? ''));
        $messageId = trim((string) ($msg['message_id'] ?? ''));

        if ($this->isAutoBounceOrSelf($fromEmail, $subject, $settings->imap_username)) {
            return ['status' => 'ignored', 'reason' => 'bounce_or_self'];
        }

        if ($messageId !== '' && Message::where('external_message_id', $messageId)->exists()) {
            return ['status' => 'ignored', 'reason' => 'duplicate_message_id'];
        }

        $body = $this->stripQuotedReply((string) ($msg['body'] ?? ''));
        if ($body === '') {
            return ['status' => 'ignored', 'reason' => 'empty_body'];
        }

        // Match the most recently contacted lead with this exact email address across all workspaces
        $lead = Lead::with('tenant')
            ->whereRaw('LOWER(email) = ?', [$fromEmail])
            ->orderByDesc('last_contacted_at')
            ->orderByDesc('id')
            ->first();

        if (!$lead || !$lead->tenant) {
            return ['status' => 'ignored', 'reason' => 'no_matching_lead'];
        }

        $result = $this->orchestrator->handleInbound(
            tenant: $lead->tenant,
            channel: 'email',
            body: $body,
            phone: $lead->phone,
            name: $msg['from_name'] ?? $lead->name,
            externalMessageId: $messageId !== '' ? $messageId : null,
            externalThreadId: $fromEmail,
            existingLead: $lead,
            sendViaWhatsApp: false,
            replySubject: $subject !== '' ? $subject : "Re: {$lead->tenant->name}",
            sendViaEmail: $autoReply
        );

        return [
            'status' => $result['ai_skipped'] ? 'matched_paused' : 'replied',
            'lead_id' => $lead->id,
            'conversation_id' => $result['conversation']->id,
        ];
    }

    /**
     * Poll the configured IMAP mailbox for unread email replies and process matching leads.
     *
     * @return array{ok: bool, checked: int, matched: int, replied: int, ignored: int, error: ?string}
     */
    public function poll(int $limit = 20): array
    {
        $settings = PlatformSetting::current();
        if (!$this->isConfigured($settings)) {
            return [
                'ok' => false,
                'checked' => 0,
                'matched' => 0,
                'replied' => 0,
                'ignored' => 0,
                'error' => 'IMAP credentials not configured in Global Settings.',
            ];
        }

        $limit = max(1, min(50, $limit));
        $autoReply = (bool) $settings->email_auto_reply_enabled;

        try {
            $messages = $this->fetchUnreadMessages($settings, $limit);
        } catch (Throwable $e) {
            Log::warning('Q4I IMAP poll failed', ['error' => $e->getMessage()]);

            return [
                'ok' => false,
                'checked' => 0,
                'matched' => 0,
                'replied' => 0,
                'ignored' => 0,
                'error' => $e->getMessage(),
            ];
        }

        $stats = ['ok' => true, 'checked' => count($messages), 'matched' => 0, 'replied' => 0, 'ignored' => 0, 'error' => null];
        foreach ($messages as $msg) {
            $res = $this->processInboundEmail($msg, $autoReply);
            if ($res['status'] === 'replied') {
                $stats['matched']++;
                $stats['replied']++;
            } elseif ($res['status'] === 'matched_paused') {
                $stats['matched']++;
            } else {
                $stats['ignored']++;
            }
        }

        return $stats;
    }

    /**
     * Fetch unread INBOX messages using ext-imap if installed, else pure-PHP IMAP4rev1 socket client.
     *
     * @return array<int, array{from_email: string, from_name: ?string, subject: string, body: string, message_id: string}>
     */
    protected function fetchUnreadMessages(PlatformSetting $settings, int $limit): array
    {
        if (function_exists('imap_open')) {
            return $this->fetchViaImapExtension($settings, $limit);
        }

        return $this->fetchViaSocket($settings, $limit);
    }

    protected function fetchViaImapExtension(PlatformSetting $settings, int $limit): array
    {
        $enc = strtolower((string) ($settings->imap_encryption ?: 'ssl'));
        $flags = match ($enc) {
            'ssl' => '/imap/ssl/novalidate-cert',
            'tls' => '/imap/tls/novalidate-cert',
            default => '/imap/notls',
        };
        $mailbox = '{' . trim((string) $settings->imap_host) . ':' . ((int) ($settings->imap_port ?: 993)) . $flags . '}INBOX';

        $conn = @imap_open($mailbox, (string) $settings->imap_username, (string) $settings->imap_password, 0, 1);
        if (!$conn) {
            throw new \RuntimeException('IMAP connect failed: ' . (imap_last_error() ?: 'unknown error'));
        }

        $out = [];
        try {
            $emails = @imap_search($conn, 'UNSEEN');
            if (is_array($emails)) {
                foreach (array_slice($emails, 0, $limit) as $msgNo) {
                    $header = @imap_headerinfo($conn, $msgNo);
                    $fromObj = $header->from[0] ?? null;
                    $fromEmail = $fromObj ? "{$fromObj->mailbox}@{$fromObj->host}" : '';
                    $fromName = isset($fromObj->personal) ? imap_utf8($fromObj->personal) : null;
                    $subject = isset($header->subject) ? imap_utf8($header->subject) : '';
                    $messageId = isset($header->message_id) ? trim((string) $header->message_id) : '';
                    $body = (string) (@imap_fetchbody($conn, $msgNo, '1') ?: @imap_body($conn, $msgNo));

                    $out[] = [
                        'from_email' => $fromEmail,
                        'from_name' => $fromName,
                        'subject' => $subject,
                        'body' => $body,
                        'message_id' => $messageId,
                    ];

                    @imap_setflag_full($conn, (string) $msgNo, '\\Seen');
                }
            }
        } finally {
            @imap_close($conn);
        }

        return $out;
    }

    /**
     * Minimal pure-PHP IMAP4rev1 socket reader (zero php-imap extension dependency).
     */
    protected function fetchViaSocket(PlatformSetting $settings, int $limit): array
    {
        $host = trim((string) $settings->imap_host);
        $port = (int) ($settings->imap_port ?: 993);
        $enc = strtolower((string) ($settings->imap_encryption ?: 'ssl'));
        $target = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;

        $ctx = stream_context_create([
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        $fp = @stream_socket_client($target, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new \RuntimeException("IMAP socket failed ({$errno}): {$errstr}");
        }
        stream_set_timeout($fp, 10);

        $readUntil = function (string $tag) use ($fp): string {
            $buf = '';
            while (!feof($fp)) {
                $line = fgets($fp, 8192);
                if ($line === false) {
                    break;
                }
                $buf .= $line;
                if (preg_match('/^' . preg_quote($tag, '/') . '\s+(OK|NO|BAD)\b/i', $line)) {
                    break;
                }
            }

            return $buf;
        };

        $escape = fn (string $v): string => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $v) . '"';

        try {
            fgets($fp, 4096); // Greeting
            fwrite($fp, 'A01 LOGIN ' . $escape((string) $settings->imap_username) . ' ' . $escape((string) $settings->imap_password) . "\r\n");
            $loginResp = $readUntil('A01');
            if (!preg_match('/^A01\s+OK\b/im', $loginResp)) {
                throw new \RuntimeException('IMAP authentication failed.');
            }

            fwrite($fp, "A02 SELECT INBOX\r\n");
            $readUntil('A02');

            fwrite($fp, "A03 SEARCH UNSEEN\r\n");
            $searchResp = $readUntil('A03');
            if (!preg_match('/^\*\s+SEARCH\s+([0-9\s]+)/im', $searchResp, $sm)) {
                fwrite($fp, "A99 LOGOUT\r\n");

                return [];
            }

            $ids = array_slice(array_values(array_filter(preg_split('/\s+/', trim($sm[1])) ?: [])), 0, $limit);
            $out = [];
            $seq = 4;
            foreach ($ids as $id) {
                $tag = 'A' . str_pad((string) $seq++, 2, '0', STR_PAD_LEFT);
                fwrite($fp, "{$tag} FETCH {$id} (BODY.PEEK[HEADER.FIELDS (FROM SUBJECT MESSAGE-ID)] BODY.PEEK[TEXT])\r\n");
                $raw = $readUntil($tag);

                $fromHeader = preg_match('/^From:\s*(.+)$/im', $raw, $fm) ? trim($fm[1]) : '';
                $fromEmail = preg_match('/<([^>]+)>/', $fromHeader, $em) ? trim($em[1]) : trim($fromHeader);
                $fromName = preg_match('/^"?([^"<]+)"?\s*</', $fromHeader, $nm) ? trim($nm[1]) : null;
                $subject = preg_match('/^Subject:\s*(.+)$/im', $raw, $sjm) ? trim($sjm[1]) : '';
                $messageId = preg_match('/^Message-ID:\s*(.+)$/im', $raw, $mid) ? trim($mid[1]) : '';

                // Extract body after first blank line following headers
                $parts = preg_split("/\r?\n\r?\n/", $raw, 2);
                $bodyRaw = $parts[1] ?? '';
                $bodyRaw = preg_replace('/\)\s*\r?\n' . preg_quote($tag, '/') . '\s+OK.*$/is', '', $bodyRaw) ?? $bodyRaw;

                $out[] = [
                    'from_email' => $fromEmail,
                    'from_name' => $fromName,
                    'subject' => $subject,
                    'body' => trim($bodyRaw),
                    'message_id' => $messageId,
                ];

                $mTag = 'A' . str_pad((string) $seq++, 2, '0', STR_PAD_LEFT);
                fwrite($fp, "{$mTag} STORE {$id} +FLAGS (\\Seen)\r\n");
                $readUntil($mTag);
            }

            fwrite($fp, "A99 LOGOUT\r\n");

            return $out;
        } finally {
            @fclose($fp);
        }
    }
}
