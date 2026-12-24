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

    // cloudflare turnstile on the register form. it runs only when enabled and
    // both keys are set; TURNSTILE_ENABLED=false turns it off for local dev.
    'turnstile' => [
        'enabled' => env('TURNSTILE_ENABLED', true),
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        'calendar_redirect' => env('GOOGLE_CALENDAR_REDIRECT_URI'),
    ],

    // meta (facebook login for business): reads instagram/facebook insights for marketing
    'meta' => [
        'client_id' => env('META_APP_ID'),
        'client_secret' => env('META_APP_SECRET'),
        'config_id' => env('META_CONFIG_ID'),
        'redirect' => env('META_REDIRECT_URI'),
        'graph_version' => env('META_GRAPH_VERSION', 'v23.0'),
    ],

    // linkedin app with "sign in with linkedin using openid connect" + "share on linkedin":
    // posts to member profiles. the version is the monthly LinkedIn-Version header (YYYYMM)
    'linkedin' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        'redirect' => env('LINKEDIN_REDIRECT_URI'),
        'version' => env('LINKEDIN_API_VERSION', '202511'),
    ],

    // the organization's telegram bot for notifications. off until all three are set
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],

    'agent' => [
        'jwt_secret' => env('AGENT_JWT_SECRET'),
        'jwt_algorithm' => env('AGENT_JWT_ALGORITHM', 'HS256'),
        'jwt_expiration' => env('AGENT_JWT_EXPIRATION', 86400),
        'api_base_url' => env('AGENT_API_BASE_URL'),
        'service_uid' => env('AGENT_SERVICE_UID', 0),
    ],

];
