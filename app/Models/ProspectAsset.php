<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProspectAsset extends Model
{
    protected $fillable = [
        'tenant_id',
        'lead_id',
        'token',
        'slug',
        'variant',
        'source_url',
        'source_platform',
        'audit_score',
        'findings',
        'views_count',
        'cta_clicks_count',
        'first_viewed_at',
        'last_viewed_at',
    ];

    protected function casts(): array
    {
        return [
            'audit_score' => 'integer',
            'findings' => 'array',
            'views_count' => 'integer',
            'cta_clicks_count' => 'integer',
            'first_viewed_at' => 'datetime',
            'last_viewed_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function routeIdentifier(): string
    {
        return $this->slug ?: $this->token;
    }

    public function publicUrl(): string
    {
        $prefix = $this->variant === 'tech_audit' ? '/a/' : '/p/';

        return url($prefix . $this->routeIdentifier());
    }

    public static function findByIdentifier(string $identifier): self
    {
        return static::with(['tenant', 'lead'])
            ->where('slug', $identifier)
            ->orWhere('token', $identifier)
            ->firstOrFail();
    }

    public function isAudit(): bool
    {
        return $this->variant === 'tech_audit';
    }
}
