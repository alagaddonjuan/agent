<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'product_url',
        'status',
        'currency',
        'external_crm_id',
        'monthly_price_ngn',
        'webhook_secret',
        'whatsapp_phone_number_id',
        'whatsapp_waba_id',
        'whatsapp_display_number',
        'whatsapp_access_token',
        'whatsapp_verify_token',
        'sender_api_url',
        'sender_api_key',
        'sender_id',
        'at_username',
        'at_sender_transactional',
        'at_sender_promotional',
        'founder_alert_phone',
        'founder_alert_email',
        'daily_outbound_cap',
        'ai_model_fast',
        'ai_model_reasoning',
        'gemini_api_key',
        'product_brain',
        'discovery_queries',
        'discovery_cities',
        'discovery_batch_size',
        'auto_dispatch_discovery',
        'auto_discovery_enabled',
        'auto_followup_enabled',
        'followup_mode',
        'outreach_strategy',
    ];

    protected $hidden = [
        'webhook_secret',
        'whatsapp_access_token',
        'sender_api_key',
        'gemini_api_key',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price_ngn' => 'decimal:2',
            'daily_outbound_cap' => 'integer',
            'whatsapp_access_token' => 'encrypted',
            'sender_api_key' => 'encrypted',
            'gemini_api_key' => 'encrypted',
            'product_brain' => 'array',
            'discovery_queries' => 'array',
            'discovery_cities' => 'array',
            'discovery_batch_size' => 'integer',
            'auto_dispatch_discovery' => 'boolean',
            'auto_discovery_enabled' => 'boolean',
            'auto_followup_enabled' => 'boolean',
        ];
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function approvalItems(): HasMany
    {
        return $this->hasMany(ApprovalItem::class);
    }

    public function webhookEvents(): HasMany
    {
        return $this->hasMany(WebhookEvent::class);
    }

    public function revenueAttributions(): HasMany
    {
        return $this->hasMany(RevenueAttribution::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(AgentActivity::class)->latest();
    }

    public function followupSequences(): HasMany
    {
        return $this->hasMany(FollowupSequence::class)->orderBy('scheduled_at');
    }

    public function prospectAssets(): HasMany
    {
        return $this->hasMany(ProspectAsset::class)->latest();
    }

    public function effectiveOutreachStrategy(): string
    {
        $val = (string) ($this->outreach_strategy ?: 'ab_auto');

        return in_array($val, ['ab_auto', 'store_preview', 'tech_audit', 'standard'], true) ? $val : 'ab_auto';
    }

    public function effectiveDiscoveryQueries(): array
    {
        $configured = array_values(array_filter(array_map('trim', (array) ($this->discovery_queries ?? []))));
        if (!empty($configured)) {
            return $configured;
        }

        return $this->slug === 'eventio'
            ? ['event planner', 'concert organizer', 'comedy show promoter', 'conference venue']
            : ['wig vendor', 'fashion boutique', 'sneaker store', 'cake vendor', 'skincare shop'];
    }

    public function effectiveDiscoveryCities(): array
    {
        $configured = array_values(array_filter(array_map('trim', (array) ($this->discovery_cities ?? []))));
        if (!empty($configured)) {
            return $configured;
        }

        return ['Lagos, Nigeria', 'Abuja, Nigeria', 'Port Harcourt, Nigeria', 'Ibadan, Nigeria', 'Accra, Ghana'];
    }

    public function effectiveDiscoveryBatchSize(): int
    {
        return max(1, min(20, (int) ($this->discovery_batch_size ?: 10)));
    }

    public function effectiveGooglePlacesKey(): ?string
    {
        return PlatformSetting::current()->google_places_api_key ?: null;
    }

    public function effectiveApifyToken(): ?string
    {
        return PlatformSetting::current()->apify_api_token ?: null;
    }

    public function activeDiscoveryEngineLabel(): string
    {
        if (filled($this->effectiveGooglePlacesKey())) {
            return 'Google Places';
        }
        if ($this->isGeminiLive()) {
            return 'Live Web Search';
        }

        return 'Sandbox';
    }

    public function effectiveGeminiKey(): ?string
    {
        return $this->gemini_api_key
            ?: PlatformSetting::current()->gemini_api_key
            ?: config('valtora.gemini.api_key')
            ?: null;
    }

    public function effectiveAiModelFast(): string
    {
        return $this->ai_model_fast
            ?: PlatformSetting::current()->ai_model_fast
            ?: config('valtora.gemini.model_fast', 'gemini-3.6-flash');
    }

    public function effectiveAiModelReasoning(): string
    {
        return $this->ai_model_reasoning
            ?: PlatformSetting::current()->ai_model_reasoning
            ?: config('valtora.gemini.model_reasoning', 'gemini-3.6-flash');
    }

    public function effectiveAtUsername(): string
    {
        return trim((string) ($this->at_username ?: PlatformSetting::current()->at_username ?: 'q4gl-ml'));
    }

    public function effectiveAtApiKey(): ?string
    {
        return $this->sender_api_key ?: PlatformSetting::current()->at_api_key ?: null;
    }

    public function effectiveAtApiUrl(): string
    {
        return trim((string) (
            $this->sender_api_url
            ?: PlatformSetting::current()->at_api_url
            ?: 'https://api.africastalking.com/version1/messaging'
        ));
    }

    public function effectiveAtSenderTransactional(): ?string
    {
        return $this->at_sender_transactional
            ?: PlatformSetting::current()->at_sender_transactional
            ?: $this->sender_id
            ?: null;
    }

    public function effectiveAtSenderPromotional(): ?string
    {
        return $this->at_sender_promotional
            ?: PlatformSetting::current()->at_sender_promotional
            ?: $this->sender_id
            ?: null;
    }

    public function effectiveWhatsAppPhoneNumberId(): ?string
    {
        return $this->whatsapp_phone_number_id
            ?: PlatformSetting::current()->whatsapp_phone_number_id
            ?: null;
    }

    public function effectiveWhatsAppAccessToken(): ?string
    {
        return $this->whatsapp_access_token
            ?: PlatformSetting::current()->whatsapp_access_token
            ?: null;
    }

    public function effectiveWhatsAppDisplayNumber(): string
    {
        return trim((string) (
            $this->whatsapp_display_number
            ?: PlatformSetting::current()->whatsapp_display_number
            ?: '+2349045936806'
        ));
    }

    public function effectiveFounderPhone(): ?string
    {
        return $this->founder_alert_phone
            ?: PlatformSetting::current()->founder_alert_phone
            ?: null;
    }

    public function effectiveFounderEmail(): ?string
    {
        return $this->founder_alert_email
            ?: PlatformSetting::current()->founder_alert_email
            ?: null;
    }

    public function isGeminiLive(): bool
    {
        return filled($this->effectiveGeminiKey());
    }

    public function isWhatsAppLive(): bool
    {
        return filled($this->effectiveWhatsAppPhoneNumberId()) && filled($this->effectiveWhatsAppAccessToken());
    }

    public function isSenderLive(): bool
    {
        return filled($this->effectiveAtApiKey());
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
