<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $fillable = [
        'conversation_id',
        'tenant_id',
        'direction',
        'sender_type',
        'body',
        'media_type',
        'media_url',
        'ai_metadata',
        'external_message_id',
        'delivery_status',
    ];

    protected function casts(): array
    {
        return [
            'ai_metadata' => 'array',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
