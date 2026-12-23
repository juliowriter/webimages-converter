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

    // Tayon media library API (app.tayon.ai)
    'tayon' => [
        'api_url' => env('TAYON_MEDIA_API_URL', 'https://app.tayon.ai'),
        'fake' => env('TAYON_MEDIA_FAKE', false),
        'max_download_mb' => (int) env('TAYON_MEDIA_MAX_MB', 8),
        // demo library folder (TAYON_MEDIA_FAKE=true); tests point it at a temp dir
        'fake_dir' => env('TAYON_MEDIA_FAKE_DIR', storage_path('app/fake-tayon')),
    ],

    // Tayon launch: app.tayon.ai Apps → Image Converter opens /tayon/connect?code=, exchanged server
    // to server. The secret is this tool's own, shared with Tayon.
    'tayon_launch' => [
        'app_url' => rtrim((string) env('TAYON_APP_URL', 'https://app.tayon.ai'), '/'),
        'secret' => env('TAYON_LAUNCH_SECRET'),
    ],

    // Cloudflare Turnstile (bot check on sign-up, sign-in, password reset and a guest's first upload)
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    // Tayon email validation (contact-api /api/validate-email, 1 credit per check). Without a key,
    // App\Services\Security\EmailValidator runs the same checks locally.
    'tayon_email' => [
        'url' => env('TAYON_EMAIL_API_URL', 'https://contact-api.tayon.ai'),
        'key' => env('TAYON_EMAIL_API_KEY'),
    ],

    'rexset' => [
        'url' => env('REXSET_EMAIL_API_URL', 'https://send.rexset.com/send.php'),
        'key' => env('REXSET_EMAIL_API_KEY'),
        'from' => env('MAIL_FROM_ADDRESS', 'webimage-notifications@tayon.app'),
        'from_name' => env('MAIL_FROM_NAME', 'Tayon WebImage'),
    ],

];
