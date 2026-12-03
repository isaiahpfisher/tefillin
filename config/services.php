<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Speech Recognition & Scripture APIs
    |--------------------------------------------------------------------------
    |
    | Both services fall back to a "fake" driver when no key is configured,
    | so the app runs end to end in development without credentials. The
    | fake drivers refuse to resolve in production.
    |
    */

    // "openai" for any OpenAI-compatible /audio/transcriptions API, or
    // "whisperai" for api.whisperai.com, which ignores the model.
    'whisper' => [
        'driver' => env('WHISPER_DRIVER', env('WHISPER_API_KEY') ? 'openai' : 'fake'),
        'key' => env('WHISPER_API_KEY'),
        'base_url' => env('WHISPER_BASE_URL', 'https://api.openai.com/v1'),
        'model' => env('WHISPER_MODEL', 'whisper-1'),
        'timeout' => (int) env('WHISPER_TIMEOUT', 90),
        // WhisperAI's model for live feedback over its realtime WebSocket.
        'realtime_model' => env('WHISPER_REALTIME_MODEL', 'whisperai-realtime-pro'),
    ],

    'esv' => [
        // On once there's a key. Nobody can choose ESV while it's off.
        'enabled' => (bool) env('ESV_ENABLED', filled(env('ESV_API_KEY'))),
        'driver' => env('ESV_DRIVER', env('ESV_API_KEY') ? 'api' : 'fake'),
        'key' => env('ESV_API_KEY'),
        'base_url' => env('ESV_BASE_URL', 'https://api.esv.org/v3'),
        'timeout' => (int) env('ESV_TIMEOUT', 10),

        // Holds ESV text for the length of a recitation (§4.3). Never "database".
        'cache_store' => env('ESV_CACHE_STORE', 'file'),
    ],

    // Grades recitations (§5.1). Without a key, development uses a simple
    // word-matching fake, which refuses to run in production. The driver is
    // claude, cohere (a stand-in until there is a Claude key) or fake.
    'claude' => [
        'driver' => env('CLAUDE_DRIVER', match (true) {
            (bool) env('CLAUDE_API_KEY', env('ANTHROPIC_API_KEY')) => 'claude',
            (bool) env('COHERE_API_KEY') => 'cohere',
            default => 'fake',
        }),
        'key' => env('CLAUDE_API_KEY', env('ANTHROPIC_API_KEY')),
        'model' => env('CLAUDE_MODEL', 'claude-opus-5-5'),
        // low, medium, high, xhigh or max. Higher is slower.
        'effort' => env('CLAUDE_EFFORT', 'low'),
        'timeout' => (float) env('CLAUDE_TIMEOUT', 120),
    ],

    'cohere' => [
        'key' => env('COHERE_API_KEY'),
        'model' => env('COHERE_MODEL', 'command-a-plus-05-2026'),
        'timeout' => (float) env('COHERE_TIMEOUT', 120),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
