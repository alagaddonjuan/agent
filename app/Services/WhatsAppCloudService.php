<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppCloudService
{
    public function sendTextMessage(Tenant $tenant, string $toPhone, string $body): array
    {
        $digits = preg_replace('/\D+/', '', $toPhone) ?? '';
        if ($digits === '') {
            return [
                'ok' => false,
                'status' => 'failed',
                'external_message_id' => null,
                'simulated' => false,
                'error' => 'Recipient phone number is empty.',
            ];
        }

        if (!$tenant->isWhatsAppLive()) {
            return [
                'ok' => true,
                'status' => 'simulated',
                'external_message_id' => 'sim_' . uniqid(),
                'simulated' => true,
                'error' => null,
            ];
        }

        $version = config('valtora.whatsapp.graph_version', 'v21.0');
        $base = rtrim(config('valtora.whatsapp.graph_base', 'https://graph.facebook.com'), '/');
        $phoneNumberId = $tenant->effectiveWhatsAppPhoneNumberId();
        $accessToken = $tenant->effectiveWhatsAppAccessToken();
        $url = "{$base}/{$version}/{$phoneNumberId}/messages";

        try {
            $response = Http::timeout(15)
                ->withToken($accessToken)
                ->post($url, [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $digits,
                    'type' => 'text',
                    'text' => [
                        'preview_url' => true,
                        'body' => $body,
                    ],
                ]);

            if ($response->successful()) {
                return [
                    'ok' => true,
                    'status' => 'sent',
                    'external_message_id' => $response->json('messages.0.id'),
                    'simulated' => false,
                    'error' => null,
                ];
            }

            Log::warning('WhatsApp Cloud API send failed', [
                'tenant' => $tenant->slug,
                'status' => $response->status(),
                'body' => substr($response->body(), 0, 500),
            ]);

            return [
                'ok' => false,
                'status' => 'failed',
                'external_message_id' => null,
                'simulated' => false,
                'error' => $response->body(),
            ];
        } catch (Throwable $e) {
            Log::warning('WhatsApp Cloud API exception', ['error' => $e->getMessage()]);

            return [
                'ok' => false,
                'status' => 'failed',
                'external_message_id' => null,
                'simulated' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function buildHandoffUrl(Tenant $tenant, string $prefillText): string
    {
        $raw = $tenant->effectiveWhatsAppDisplayNumber();
        $digits = preg_replace('/\D+/', '', $raw) ?? '2349045936806';

        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($prefillText);
    }

    /**
     * Extract normalized inbound messages from a Meta WhatsApp Cloud API webhook payload.
     */
    public function parseInboundPayload(array $payload): array
    {
        $messages = [];
        foreach (($payload['entry'] ?? []) as $entry) {
            foreach (($entry['changes'] ?? []) as $change) {
                $value = $change['value'] ?? [];
                $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;
                $contacts = collect($value['contacts'] ?? [])->keyBy('wa_id');

                foreach (($value['messages'] ?? []) as $msg) {
                    $from = $msg['from'] ?? null;
                    if (!$from) {
                        continue;
                    }
                    $type = $msg['type'] ?? 'text';
                    $text = match ($type) {
                        'text' => $msg['text']['body'] ?? '',
                        'button' => $msg['button']['text'] ?? '',
                        'interactive' => $msg['interactive']['button_reply']['title']
                            ?? $msg['interactive']['list_reply']['title']
                            ?? '',
                        'image' => $msg['image']['caption'] ?? '[Sent an image]',
                        'audio' => '[Sent a voice note]',
                        default => "[Sent {$type}]",
                    };

                    $messages[] = [
                        'phone_number_id' => $phoneNumberId,
                        'from' => '+' . ltrim($from, '+'),
                        'profile_name' => $contacts->get($from)['profile']['name'] ?? 'WhatsApp Prospect',
                        'message_id' => $msg['id'] ?? null,
                        'media_type' => $type === 'text' ? null : $type,
                        'text' => $text,
                    ];
                }
            }
        }

        return $messages;
    }
}
