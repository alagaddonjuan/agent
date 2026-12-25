<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowupSequence extends Model
{
    protected $fillable = [
        'tenant_id',
        'lead_id',
        'step_number',
        'channel',
        'status',
        'scheduled_at',
        'sent_at',
        'message_body',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'step_number' => 'integer',
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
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

    public function delayHours(): int
    {
        return match ($this->step_number) {
            1 => 2,
            2 => 24,
            3 => 72,
            default => 24,
        };
    }
}
