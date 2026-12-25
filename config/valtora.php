<?php

return [
    'brand' => [
        'name' => 'Q4I Growth',
        'tagline' => 'Autonomous Revenue & Closer OS',
        'parent' => 'Q4I Limited',
        'engine' => 'Q4I Neural Engine',
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'endpoint' => env('GEMINI_API_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta/interactions'),
        'api_revision' => env('GEMINI_API_REVISION', '2026-05-20'),
        'model_fast' => env('GEMINI_MODEL_FAST', 'gemini-3.6-flash'),
        'model_lite' => env('GEMINI_MODEL_LITE', 'gemini-3.5-flash-lite'),
        'model_reasoning' => env('GEMINI_MODEL_REASONING', 'gemini-3.6-flash'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 25),
    ],

    'whatsapp' => [
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v21.0'),
        'graph_base' => env('WHATSAPP_GRAPH_BASE', 'https://graph.facebook.com'),
    ],

    'crm_api_token' => env('VALTORA_CRM_API_TOKEN', 'q4i-crm-dev-token'),
];
