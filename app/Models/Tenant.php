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

    public function isSenderLive(): bool
    {
        return filled($this->sender_api_key);
    }

    public function effectiveGeminiKey(): ?string
    {
        return $this->gemini_api_key ?: config('valtora.gemini.api_key') ?: null;
    }

    public function isGeminiLive(): bool
    {
        return filled($this->effectiveGeminiKey());
    }

    public function isWhatsAppLive(): bool
    {
        return filled($this->whatsapp_phone_number_id) && filled($this->whatsapp_access_token);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
