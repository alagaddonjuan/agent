<?php

namespace App\Services;

use App\Models\AgentActivity;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class Q4iSenderService
{
    /**
     * Check whether Nigeria's promotional SMS window (08:00 - 20:00 Africa/Lagos) is currently open.
     */
    public function isPromoWindowOpen(?Carbon $now = null): bool
    {
        $lagos = ($now ? $now->copy() : now())->timezone('Africa/Lagos');

        return $lagos->hour >= 8 && $lagos->hour < 20;
    }

    /**
     * Return the next safe promotional send timestamp (08:05 Africa/Lagos) converted to UTC.
     */
    public function nextPromoWindowUtc(?Carbon $now = null): Carbon
    {
        $lagos = ($now ? $now->copy() : now())->timezone('Africa/Lagos');
        if ($lagos->hour < 8) {
            return $lagos->setTime(8, 5, 0)->utc();
        }

        return $lagos->addDay()->setTime(8, 5, 0)->utc();
    }

    /**
     * Normalize Nigerian & international phone numbers to E.164 format (+234...).
     */
    public function normalizePhone(string $raw): string
    {
        $clean = preg_replace('/[^\d+]/', '', trim($raw)) ?? '';
        if (str_starts_with($clean, '+')) {
            return $clean;
        }
        $digits = preg_replace('/\D+/', '', $clean) ?? '';
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return '+234' . substr($digits, 1);
        }
        if (strlen($digits) === 10 && preg_match('/^[789]/', $digits)) {
            return '+234' . $digits;
        }

        return $digits !== '' ? '+' . $digits : '';
    }

    /**
     * Convert text to pure GSM-7 ASCII so Africa's Talking bills 160 chars/page
     * instead of forcing 70-char UCS-2 Unicode multi-page billing (e.g. from Naira symbol or em-dashes).
     */
    public function toGsm7(string $text): string
    {
        $map = [
            '₦' => 'N',
            '—' => '-',
            '–' => '-',
            '―' => '-',
            '’' => "'",
            '‘' => "'",
            '“' => '"',
            '”' => '"',
            '•' => '-',
            '·' => '-',
            '…' => '...',
            '→' => '->',
            '✓' => '',
            '✦' => '',
            ' ' => ' ',
        ];
        $clean = strtr($text, $map);
        $clean = preg_replace('/[\r\n\t]+/', ' ', $clean) ?? $clean;
        // Strip remaining non-ASCII bytes (emojis/symbols that force UCS-2)
        $clean = preg_replace('/[^\x20-\x7E]/', '', $clean) ?? $clean;
        $clean = preg_replace('/\s{2,}/', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * Streamline any promotional/outreach SMS to strictly 1 GSM-7 SMS page (<= $maxChars, default 155)
     * with a guaranteed short clickable URL preserved at the end.
     */
    public function formatSinglePageSms(string $message, ?string $fallbackUrl = null, int $maxChars = 155): string
    {
        // Strip verbose labels and bloated ?text=... prefill query strings on wa.me links
        $raw = preg_replace('/\bWhatsApp\s+Handoff:\s*/i', '', $message) ?? $message;
        $raw = preg_replace('#(https?://wa\.me/\d+)\?[^\s]+#i', '$1', $raw) ?? $raw;
        $clean = $this->toGsm7($raw);

        // Extract first URL (or use fallback short URL) so it is ALWAYS preserved
        $url = '';
        if (preg_match('#https?://[^\s]+#i', $clean, $m)) {
            $url = rtrim($m[0], '.,;:)');
            $clean = trim(str_replace($m[0], '', $clean));
        } elseif (filled($fallbackUrl)) {
            $fb = preg_replace('#(https?://wa\.me/\d+)\?[^\s]+#i', '$1', trim((string) $fallbackUrl)) ?? trim((string) $fallbackUrl);
            $url = $this->toGsm7($fb);
        }

        // Remove duplicate spaces or trailing dangling punctuation
        $clean = preg_replace('/\s{2,}/', ' ', $clean) ?? $clean;
        $clean = rtrim($clean, " \t\n\r\0\x0B,;:-");

        if ($url === '') {
            if (strlen($clean) <= $maxChars) {
                return $clean;
            }
            $cut = substr($clean, 0, $maxChars - 3);
            $lastSpace = strrpos($cut, ' ');

            return rtrim($lastSpace !== false ? substr($cut, 0, $lastSpace) : $cut, " ,;:-") . '...';
        }

        $budget = max(20, $maxChars - strlen($url) - 1);
        if (strlen($clean) > $budget) {
            $cut = substr($clean, 0, $budget);
            $lastSpace = strrpos($cut, ' ');
            $body = $lastSpace !== false && $lastSpace > 15 ? substr($cut, 0, $lastSpace) : $cut;
            $clean = rtrim($body, " ,;:-.");
        }

        return trim($clean . ' ' . $url);
    }

    /**
     * Build a clean short wa.me link (no ?text=... query bloat) for 1-page SMS messages.
     */
    public function shortWaUrl(Tenant $tenant): string
    {
        $digits = preg_replace('/\D+/', '', $tenant->effectiveWhatsAppDisplayNumber()) ?? '2348126461784';

        return 'https://wa.me/' . $digits;
    }

    /**
     * Send SMS via Africa's Talking Direct REST API with dual Sender IDs and 8AM-8PM WAT promo guardrail.
     * Enforces strictly 1 GSM-7 SMS page (<= 155 chars) with clickable URL when $singlePage is true.
     */
    public function sendSms(
        Tenant $tenant,
        string $toPhone,
        string $message,
        string $smsType = 'transactional',
        ?Carbon $now = null,
        ?string $fallbackUrl = null,
        bool $singlePage = true
    ): array {
        $to = $this->normalizePhone($toPhone);
        if ($to === '') {
            return [
                'ok' => false,
                'status' => 'failed',
                'simulated' => false,
                'channel' => 'sms',
                'sms_type' => $smsType,
                'error' => 'Recipient phone number is empty or invalid.',
            ];
        }

        $smsType = $smsType === 'promotional' ? 'promotional' : 'transactional';
        $message = $singlePage
            ? $this->formatSinglePageSms($message, $fallbackUrl ?: $this->shortWaUrl($tenant), 155)
            : $this->toGsm7($message);

        // Enforce Africa's Talking / NCC 8:00 AM - 8:00 PM WAT promotional window
        if ($smsType === 'promotional' && !$this->isPromoWindowOpen($now)) {
            $scheduledFor = $this->nextPromoWindowUtc($now);

            return [
                'ok' => true,
                'status' => 'scheduled',
                'scheduled_for' => $scheduledFor,
                'simulated' => false,
                'channel' => 'sms',
                'sms_type' => 'promotional',
                'to' => $to,
                'sender_id' => $tenant->effectiveAtSenderPromotional(),
                'note' => 'Held outside 8:00 AM – 8:00 PM WAT window; scheduled for ' . $scheduledFor->copy()->timezone('Africa/Lagos')->format('M j, g:i A') . ' WAT.',
            ];
        }

        $username = $tenant->effectiveAtUsername();
        $apiKey = trim((string) ($tenant->effectiveAtApiKey() ?: ''));
        $senderId = trim((string) (
            $smsType === 'promotional'
                ? ($tenant->effectiveAtSenderPromotional() ?: '')
                : ($tenant->effectiveAtSenderTransactional() ?: '')
        ));

        $configuredUrl = $tenant->effectiveAtApiUrl();
        $endpoint = strtolower($username) === 'sandbox'
            ? 'https://api.sandbox.africastalking.com/version1/messaging'
            : (str_contains($configuredUrl, 'africastalking.com')
                ? $configuredUrl
                : 'https://api.africastalking.com/version1/messaging');

        if ($apiKey === '') {
            return [
                'ok' => true,
                'status' => 'simulated',
                'simulated' => true,
                'channel' => 'sms',
                'sms_type' => $smsType,
                'username' => $username,
                'sender_id' => $senderId ?: '(default)',
                'to' => $to,
                'endpoint' => $endpoint,
                'final_message' => $message,
                'chars' => strlen($message),
            ];
        }

        try {
            $payload = [
                'username' => $username,
                'to' => $to,
                'message' => $message,
            ];
            if ($senderId !== '') {
                $payload['from'] = $senderId;
            }

            $response = Http::timeout(15)
                ->asForm()
                ->withHeaders([
                    'apiKey' => $apiKey,
                    'Accept' => 'application/json',
                ])
                ->post($endpoint, $payload);

            if ($response->successful()) {
                $recipients = $response->json('SMSMessageData.Recipients', []);
                $first = $recipients[0] ?? [];

                return [
                    'ok' => true,
                    'status' => 'sent',
                    'simulated' => false,
                    'channel' => 'sms',
                    'sms_type' => $smsType,
                    'sender_id' => $senderId ?: '(default)',
                    'to' => $to,
                    'cost' => $first['cost'] ?? null,
                    'message_id' => $first['messageId'] ?? null,
                    'provider_status' => $first['status'] ?? 'Success',
                    'final_message' => $message,
                    'chars' => strlen($message),
                ];
            }

            Log::warning("Africa's Talking SMS non-2xx", [
                'tenant' => $tenant->slug,
                'status' => $response->status(),
                'body' => substr($response->body(), 0, 400),
            ]);

            return [
                'ok' => false,
                'status' => 'failed',
                'simulated' => false,
                'channel' => 'sms',
                'sms_type' => $smsType,
                'error' => $response->body(),
            ];
        } catch (Throwable $e) {
            Log::warning("Africa's Talking SMS exception", ['error' => $e->getMessage()]);

            return [
                'ok' => false,
                'status' => 'failed',
                'simulated' => false,
                'channel' => 'sms',
                'sms_type' => $smsType,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function sendEmail(
        string $toEmail,
        string $subject,
        string $body,
        ?Tenant $tenant = null,
        ?string $ctaUrl = null,
        ?string $ctaLabel = null,
        ?string $waUrl = null,
        ?string $eyebrow = null,
        ?string $headline = null
    ): array {
        if (!filled($toEmail)) {
            return ['ok' => false, 'status' => 'failed', 'simulated' => false, 'error' => 'Missing email'];
        }

        try {
            $brain = $tenant?->product_brain ?? [];
            $viewData = [
                'brandName' => 'Q4I Growth',
                'workspaceName' => $tenant?->name ?? 'Q4I Growth',
                'productUrl' => $tenant?->product_url ?? 'https://q4iltd.com',
                'eyebrow' => $eyebrow ?: ($tenant ? 'Q4I Outreach' : 'Q4I Notification'),
                'headline' => $headline ?: $subject,
                'bodyText' => $body,
                'highlightText' => $brain['pricing'] ?? null,
                'ctaUrl' => $ctaUrl ?: ($brain['onboarding_url'] ?? $tenant?->product_url ?? 'https://q4iltd.com'),
                'ctaLabel' => $ctaLabel ?: ($tenant?->slug === 'eventio' ? 'Launch Your Event Page' : 'Open Free Storefront'),
                'waUrl' => $waUrl,
            ];

            $html = view('emails.q4i-outreach', $viewData)->render();

            Mail::send([], [], function ($message) use ($toEmail, $subject, $html, $body) {
                $message->to($toEmail)
                    ->subject($subject)
                    ->html($html)
                    ->text($body);
            });

            $mailer = (string) config('mail.default');

            return [
                'ok' => true,
                'status' => 'sent',
                'simulated' => in_array($mailer, ['log', 'array'], true),
                'mailer' => $mailer,
            ];
        } catch (Throwable $e) {
            Log::warning('Q4I Email dispatch exception', ['error' => $e->getMessage()]);

            return ['ok' => false, 'status' => 'failed', 'simulated' => false, 'error' => $e->getMessage()];
        }
    }

    public function buildDigestMetrics(Tenant $tenant): array
    {
        $today = now()->toDateString();

        return [
            'workspaceName' => $tenant->name,
            'timestampWat' => now()->timezone('Africa/Lagos')->format('M j, Y H:i') . ' WAT',
            'leadsToday' => $tenant->leads()->whereDate('created_at', $today)->count(),
            'messagesToday' => $tenant->messages()->whereDate('created_at', $today)->count(),
            'approvalsPending' => $tenant->approvalItems()->where('status', 'pending')->count(),
            'scheduledPromo' => $tenant->approvalItems()->where('status', 'scheduled')->count(),
            'escalationsOpen' => $tenant->conversations()->where('status', 'escalated')->count(),
            'revenueToday' => (float) $tenant->revenueAttributions()->whereDate('occurred_at', $today)->sum('amount'),
            'revenueTotal' => (float) $tenant->revenueAttributions()->sum('amount'),
            'paidTotal' => $tenant->leads()->where('stage', 'paid')->count(),
            'dashboardUrl' => url('/app'),
        ];
    }

    public function sendDigestEmail(Tenant $tenant, string $toEmail, array $metrics, string $plainSummary): array
    {
        if (!filled($toEmail)) {
            return ['ok' => false, 'status' => 'failed', 'simulated' => false, 'error' => 'Missing email'];
        }

        try {
            $html = view('emails.q4i-digest', $metrics)->render();
            $subject = "Q4I Growth Daily Digest — {$tenant->name}";

            Mail::send([], [], function ($message) use ($toEmail, $subject, $html, $plainSummary) {
                $message->to($toEmail)
                    ->subject($subject)
                    ->html($html)
                    ->text($plainSummary);
            });

            $mailer = (string) config('mail.default');

            return [
                'ok' => true,
                'status' => 'sent',
                'simulated' => in_array($mailer, ['log', 'array'], true),
                'mailer' => $mailer,
            ];
        } catch (Throwable $e) {
            Log::warning('Q4I Digest Email exception', ['error' => $e->getMessage()]);

            return ['ok' => false, 'status' => 'failed', 'simulated' => false, 'error' => $e->getMessage()];
        }
    }

    public static function recordActivity(
        Tenant $tenant,
        string $category,
        string $title,
        ?string $details = null,
        ?int $leadId = null,
        ?string $channel = null,
        string $status = 'success',
        array $meta = []
    ): AgentActivity {
        return AgentActivity::create([
            'tenant_id' => $tenant->id,
            'lead_id' => $leadId,
            'category' => $category,
            'channel' => $channel,
            'title' => mb_substr($title, 0, 180),
            'details' => $details,
            'status' => $status,
            'meta' => empty($meta) ? null : $meta,
        ]);
    }

    public function sendFounderDigest(Tenant $tenant, WhatsAppCloudService $whatsapp): array
    {
        $today = now()->toDateString();
        $leadsToday = $tenant->leads()->whereDate('created_at', $today)->count();
        $messagesToday = $tenant->messages()->whereDate('created_at', $today)->count();
        $approvalsPending = $tenant->approvalItems()->where('status', 'pending')->count();
        $scheduledPromo = $tenant->approvalItems()->where('status', 'scheduled')->count();
        $escalationsOpen = $tenant->conversations()->where('status', 'escalated')->count();
        $revenueToday = (float) $tenant->revenueAttributions()->whereDate('occurred_at', $today)->sum('amount');
        $revenueTotal = (float) $tenant->revenueAttributions()->sum('amount');
        $paidTotal = $tenant->leads()->where('stage', 'paid')->count();

        $summary = sprintf(
            "Q4I Growth Digest · %s (%s)\n" .
            "• New leads today: %d\n" .
            "• Messages exchanged today: %d\n" .
            "• Revenue attributed today: ₦%s\n" .
            "• Total workspace GMV: ₦%s (%d paid leads)\n" .
            "• Pending approvals: %d | Scheduled SMS: %d | Escalations: %d",
            $tenant->name,
            now()->timezone('Africa/Lagos')->format('M j, Y H:i') . ' WAT',
            $leadsToday,
            $messagesToday,
            number_format($revenueToday, 0),
            number_format($revenueTotal, 0),
            $paidTotal,
            $approvalsPending,
            $scheduledPromo,
            $escalationsOpen
        );

        $channelsSent = [];

        $founderPhone = $tenant->effectiveFounderPhone();
        $founderEmail = $tenant->effectiveFounderEmail();

        if (filled($founderPhone)) {
            $wa = $whatsapp->sendTextMessage($tenant, $founderPhone, $summary);
            $channelsSent[] = 'whatsapp:' . $wa['status'];
            if (!$wa['ok'] || $wa['simulated']) {
                // Founder digests always use the 24/7 transactional Sender ID (multi-line allowed)
                $sms = $this->sendSms($tenant, $founderPhone, $summary, 'transactional', null, null, false);
                $channelsSent[] = 'sms:' . $sms['status'];
            }
        }

        if (filled($founderEmail)) {
            $metrics = $this->buildDigestMetrics($tenant);
            $mail = $this->sendDigestEmail($tenant, $founderEmail, $metrics, $summary);
            $channelsSent[] = 'email:' . $mail['status'];
        }

        if (empty($channelsSent)) {
            $channelsSent[] = 'log:simulated';
        }

        $activity = self::recordActivity(
            tenant: $tenant,
            category: 'digest',
            title: 'Founder Progress Digest Dispatched',
            details: $summary,
            channel: implode(', ', $channelsSent),
            status: 'success',
            meta: [
                'leads_today' => $leadsToday,
                'messages_today' => $messagesToday,
                'revenue_today' => $revenueToday,
                'revenue_total' => $revenueTotal,
                'channels' => $channelsSent,
            ]
        );

        return [
            'summary' => $summary,
            'channels' => $channelsSent,
            'activity' => $activity,
        ];
    }
}
