<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Lead extends Model
{
    protected $fillable = [
        'tenant_id',
        'external_user_id',
        'name',
        'business_name',
        'phone',
        'email',
        'social_handle',
        'website_url',
        'place_id',
        'city',
        'source',
        'stage',
        'ai_grade',
        'ai_score',
        'ai_reasoning',
        'draft_pitch',
        'wa_handoff_url',
        'attribution_ref',
        'outreach_variant',
        'autopilot_enabled',
        'escalated_to_human',
        'opted_out',
        'attributed_revenue',
        'metadata',
        'last_contacted_at',
    ];

    protected function casts(): array
    {
        return [
            'ai_score' => 'integer',
            'autopilot_enabled' => 'boolean',
            'escalated_to_human' => 'boolean',
            'opted_out' => 'boolean',
            'attributed_revenue' => 'decimal:2',
            'metadata' => 'array',
            'last_contacted_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function approvalItems(): HasMany
    {
        return $this->hasMany(ApprovalItem::class);
    }

    public function revenueAttributions(): HasMany
    {
        return $this->hasMany(RevenueAttribution::class);
    }

    public function followupSequences(): HasMany
    {
        return $this->hasMany(FollowupSequence::class)->orderBy('step_number');
    }

    public function prospectAssets(): HasMany
    {
        return $this->hasMany(ProspectAsset::class)->latest();
    }

    public function latestAsset(): HasOne
    {
        return $this->hasOne(ProspectAsset::class)->latestOfMany();
    }

    public function hasOpenWhatsAppWindow(?Carbon $now = null): bool
    {
        return $this->conversations()
            ->where('channel', 'whatsapp')
            ->where('window_expires_at', '>', $now ?: now())
            ->exists();
    }
}
