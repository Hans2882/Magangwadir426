<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ai_ocr' => [
        'driver' => env('AI_OCR_DRIVER', 'qwen'),
    ],

    'qwen' => [
        'strict'   => env('QWEN_STRICT_MODE', true),
        'protocol' => env('QWEN_PROTOCOL', 'ollama'),
        'base_url' => env('QWEN_API_BASE_URL', 'http://127.0.0.1:11434'),
        'api_key'  => env('QWEN_API_KEY'),
        'model'    => env('QWEN_MODEL', 'qwen3.5:9b'),
        'timeout'  => (int) env('QWEN_TIMEOUT', 120),
        'num_ctx'  => (int) env('QWEN_NUM_CTX', 8192),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
    ],

    'tesseract' => [
        'enabled' => env('TESSERACT_ENABLED', true),
        'path'    => env('TESSERACT_PATH', 'tesseract'),
        'lang'    => env('TESSERACT_LANG', 'ind+eng'),
    ],

    'web_api' => [
        'key' => env('WEB_API_KEY'),
    ],

    'polinema' => [
        'base_url' => env('POLINEMA_API_BASE_URL', 'http://api.polinema.ac.id/bidang_iv'),
        'username' => env('POLINEMA_API_USERNAME', ''),
        'password' => env('POLINEMA_API_PASSWORD', ''),
        'enabled'  => env('POLINEMA_SSO_ENABLED', true),
    ],

];
