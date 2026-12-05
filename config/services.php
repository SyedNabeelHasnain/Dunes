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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'places_api_key' => env('GOOGLE_PLACES_API_KEY', env('GOOGLE_MAPS_API_KEY')),
        'place_id' => env('GOOGLE_PLACE_ID', 'ChIJbWsIEIVEdEER4uHEhb2dbcQ'),
        'site_verification' => env('GOOGLE_SITE_VERIFICATION', ''),
        'search_console_token' => env('GSC_OAUTH_ACCESS_TOKEN', ''),
    ],

    'bing' => [
        'site_verification' => env('BING_SITE_VERIFICATION', ''),
        'webmaster_api_key' => env('BING_WEBMASTER_API_KEY', ''),
    ],

    'seo' => [
        'server_access_log_path' => env('SERVER_ACCESS_LOG_PATH', ''),
    ],

    'deepl' => [
        'auth_key' => env('DEEPL_AUTH_KEY', ''),
        'endpoint_type' => env('DEEPL_ENDPOINT_TYPE', 'free'),
    ],

    'auto_blog' => [
        'llm' => [
            'anthropic' => env('ANTHROPIC_API_KEY', ''),
            'gemini' => env('GEMINI_API_KEY', ''),
            'openai' => env('OPENAI_API_KEY', ''),
            'openrouter' => env('OPENROUTER_API_KEY', ''),
        ],
        'pexels' => env('PEXELS_API_KEY', ''),
        'pixabay' => env('PIXABAY_API_KEY', ''),
    ],

    'yandex' => [
        'site_verification' => env('YANDEX_SITE_VERIFICATION', ''),
    ],

    'baidu' => [
        'site_verification' => env('BAIDU_SITE_VERIFICATION', ''),
    ],

    'clarity' => [
        'id' => env('CLARITY_ID', 'z79y89wha9'),
    ],

    'tripadvisor' => [
        'api_key' => env('TRIPADVISOR_API_KEY'),
        'location_id' => env('TRIPADVISOR_LOCATION_ID', '29026644'),
    ],

    'ziina' => [
        'webhook_secret' => env('ZIINA_WEBHOOK_SECRET', ''),
    ],

    'cron' => [
        'secret_token' => env('CRON_SECRET_TOKEN', ''),
    ],

    'meta' => [
        'graph_version' => env('META_GRAPH_VERSION', 'v21.0'),
    ],

    'admin' => [
        'recovery_password' => env('ADMIN_PASSWORD'),
    ],

];
