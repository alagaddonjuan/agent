<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformSetting extends Model
{
    protected $fillable = [
        'gemini_api_key',
        'ai_model_fast',
        'ai_model_reasoning',
        'at_username',
        'at_api_key',
        'at_api_url',
        'at_sender_transactional',
        'at_sender_promotional',
        'whatsapp_waba_id',
        'whatsapp_phone_number_id',
        'whatsapp_display_number',
        'whatsapp_access_token',
        'whatsapp_verify_token',
        'google_places_api_key',
        'apify_api_token',
        'imap_host',
        'imap_port',
        'imap_encryption',
        'imap_username',
        'imap_password',
        'email_auto_reply_enabled',
        'founder_alert_phone',
        'founder_alert_email',
        'auto_discovery_enabled',
        'auto_followup_enabled',
    ];

    protected $hidden = [
        'gemini_api_key',
        'at_api_key',
        'whatsapp_access_token',
        'google_places_api_key',
        'apify_api_token',
        'imap_password',
    ];

    protected function casts(): array
    {
        return [
            'gemini_api_key' => 'encrypted',
            'at_api_key' => 'encrypted',
            'whatsapp_access_token' => 'encrypted',
            'google_places_api_key' => 'encrypted',
            'apify_api_token' => 'encrypted',
            'imap_password' => 'encrypted',
            'imap_port' => 'integer',
            'email_auto_reply_enabled' => 'boolean',
            'auto_discovery_enabled' => 'boolean',
            'auto_followup_enabled' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return static::firstOrCreate(
            ['id' => 1],
            [
                'ai_model_fast' => config('valtora.gemini.model_fast', 'gemini-3.6-flash'),
                'ai_model_reasoning' => config('valtora.gemini.model_reasoning', 'gemini-3.6-flash'),
                'at_username' => 'q4gl-ml',
                'at_api_url' => 'https://api.africastalking.com/version1/messaging',
                'whatsapp_display_number' => '+2349045936806',
                'whatsapp_verify_token' => 'q4i_global_verify_2026',
            ]
        );
    }
}
