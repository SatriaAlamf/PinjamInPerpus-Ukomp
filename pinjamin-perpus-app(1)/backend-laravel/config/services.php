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

    /*
    |--------------------------------------------------------------------------
    | Firebase Cloud Messaging (FCM)
    |--------------------------------------------------------------------------
    |
    | Option A (recommended): FCM HTTP v1 API with service account
    |   - FCM_PROJECT_ID: Your Firebase project ID
    |   - FCM_CREDENTIALS_PATH: Path to service-account.json (relative to base_path)
    |
    | Option B (simpler): Legacy FCM API with server key
    |   - FCM_SERVER_KEY: Server key from Firebase Console
    |
    */
    'fcm' => [
        'project_id' => env('FCM_PROJECT_ID'),
        'credentials_path' => env('FCM_CREDENTIALS_PATH'),
        'server_key' => env('FCM_SERVER_KEY'),
    ],

    'notifications' => [
        'logo_url' => env('NOTIFICATION_LOGO_URL'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
    ],

    'midtrans' => [
        'merchant_id' => env('MIDTRANS_MERCHANT_ID'),
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'is_production' => env('MIDTRANS_IS_PRODUCTION', false),
        'base_url' => env('MIDTRANS_BASE_URL', 'https://app.sandbox.midtrans.com'),
        'api_base_url' => env('MIDTRANS_API_BASE_URL', 'https://api.sandbox.midtrans.com'),
        'callback_base_url' => env('MIDTRANS_CALLBACK_BASE_URL'),
        'enabled_payments' => env('MIDTRANS_ENABLED_PAYMENTS'),
        'expiry_minutes' => env('MIDTRANS_EXPIRY_MINUTES', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cloudflare Turnstile
    |--------------------------------------------------------------------------
    |
    | 'enabled'  : kill switch. false = enforcement dimatikan (rollback tanpa deploy).
    | 'sitekey'  : PUBLIK. Dipakai halaman host /captcha dan endpoint config Android.
    | 'secret'   : RAHASIA. Hanya untuk siteverify. Jangan pernah dikirim ke klien.
    |
    | 'expected_hostnames' kosong berarti pemeriksaan hostname dilewati. Itu hanya
    | boleh terjadi di development (test keys tidak mengembalikan hostname bermakna).
    | Di produksi WAJIB diisi — lihat scripts/check-turnstile-keys.sh.
    |
    */

    'turnstile' => [
        'enabled' => (bool) env('TURNSTILE_ENFORCE', false),
        'sitekey' => env('TURNSTILE_SITEKEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
        'expected_hostnames' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TURNSTILE_EXPECTED_HOSTNAMES', ''))
        ))),
        'timeout' => (int) env('TURNSTILE_TIMEOUT', 5),
        // Token Cloudflare berlaku 300 detik; verdict tidak perlu disimpan lebih lama.
        'verdict_ttl' => 300,
        // Dikirim hanya bila IP kita benar-benar dapat dipercaya (trustProxies benar).
        'send_remote_ip' => (bool) env('TURNSTILE_SEND_REMOTE_IP', false),
    ],

];
