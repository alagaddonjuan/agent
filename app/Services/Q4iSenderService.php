<?php

namespace App\Services;

use App\Models\AgentActivity;
use App\Models\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class Q4iSenderService
{
    public function sendSms(Tenant $tenant, string $toPhone, string $message): array
    {
        $endpoint = trim((string) ($tenant->sender_api_url ?: 'https://sender.q4iltd.com/api/v1/sms/send'));
        $apiKey = $tenant->sender_api_key;
        $senderId = $tenant->sender_id ?: 'Q4I';

        if (!filled($apiKey)) {
            return [
                'ok' => true,
                'status' => 'simulated',
                'simulated' => true,
                'channel' => 'sms',
                'endpoint' => $endpoint,
            ];
        }

        try {
            $response = Http::timeout(15)
                ->withToken($apiKey)
                ->post($endpoint, [
                    'to' => $toPhone,
                    'sender_id' => $senderId,
                    'message' => $message,
                ]);

            if ($response->successful()) {
                return [
                    'ok' => true,
                    'status' => 'sent',
                    'simulated' => false,
                    'channel' => 'sms',
                    'response' => $response->json(),
                ];
            }

            Log::warning('Q4I Sender SMS non-2xx', [
                'tenant' => $tenant->slug,
                'status' => $response->status(),
                'body' => substr($response->body(), 0, 400),
            ]);

            return [
                'ok' => false,
                'status' => 'failed',
                'simulated' => false,
                'channel' => 'sms',
                'error' => $response->body(),
            ];
        } catch (Throwable $e) {
            Log::warning('Q4I Sender SMS exception', ['error' => $e->getMessage()]);

            return [
                'ok' => false,
                'status' => 'failed',
                'simulated' => false,
                'channel' => 'sms',
                'error' => $e->getMessage(),
            ];
        }
    }

    public function sendEmail(string $toEmail, string $subject, string $body): array
    {
        if (!filled($toEmail)) {
            return ['ok' => false, 'status' => 'failed', 'simulated' => false, 'error' => 'Missing email'];
        }

        try {
            Mail::raw($body, function ($message) use ($toEmail, $subject) {
                $message->to($toEmail)->subject($subject);
            });

            return ['ok' => true, 'status' => 'sent', 'simulated' => config('mail.default') === 'log'];
        } catch (Throwable $e) {
            Log::warning('Q4I Email dispatch exception', ['error' => $e->getMessage()]);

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
            "• Pending approvals: %d | Open escalations: %d",
            $tenant->name,
            now()->format('M j, Y H:i'),
            $leadsToday,
            $messagesToday,
            number_format($revenueToday, 0),
            number_format($revenueTotal, 0),
            $paidTotal,
            $approvalsPending,
            $escalationsOpen
        );

        $channelsSent = [];

        if (filled($tenant->founder_alert_phone)) {
            $wa = $whatsapp->sendTextMessage($tenant, $tenant->founder_alert_phone, $summary);
            $channelsSent[] = 'whatsapp:' . $wa['status'];
            if (!$wa['ok'] || $wa['simulated']) {
                $sms = $this->sendSms($tenant, $tenant->founder_alert_phone, $summary);
                $channelsSent[] = 'sms:' . $sms['status'];
            }
        }

        if (filled($tenant->founder_alert_email)) {
            $mail = $this->sendEmail($tenant->founder_alert_email, "Q4I Growth Daily Digest — {$tenant->name}", $summary);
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
