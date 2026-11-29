<?php

return [
    'nexora_ai' => [
        'enabled' => (bool) env('NEXORA_AI_ENABLED', false),
        'document_sharing_enabled' => (bool) env('NEXORA_AI_DOCUMENT_SHARING_ENABLED', false),
        'base_url' => env('NEXORA_AI_BASE_URL'),
        'token' => env('NEXORA_AI_TOKEN'),
        'timeout' => (int) env('NEXORA_AI_TIMEOUT', 30),
    ],
    'trace_find_sms' => [
        'url' => env('TRACE_FIND_SMS_URL'),
        'token' => env('TRACE_FIND_SMS_TOKEN'),
    ],
    'nexora_staff_sms' => [
        'url' => env('NEXORA_STAFF_SMS_URL'),
        'token' => env('NEXORA_STAFF_SMS_TOKEN'),
    ],
    'nexora_public_sms' => [
        'url' => env('NEXORA_PUBLIC_SMS_URL'),
        'token' => env('NEXORA_PUBLIC_SMS_TOKEN'),
    ],
    'nexora_group_sms' => [
        'url' => env('NEXORA_GROUP_SMS_URL'),
        'token' => env('NEXORA_GROUP_SMS_TOKEN'),
    ],
    'nexora_group_ceo_bootstrap_key' => env('NEXORA_GROUP_CEO_BOOTSTRAP_KEY'),
];
