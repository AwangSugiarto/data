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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'simak' => [
        'base_url' => env('SIMAK_BASE_URL', 'https://adminsimak.radenfatah.ac.id/api/v1'),
        'token' => env('SIMAK_TOKEN'),
        'mahasiswa_endpoint' => env('SIMAK_MAHASISWA_ENDPOINT', '/mahasiswa'),
        'mahasiswa_baru_endpoint' => env('SIMAK_MAHASISWA_BARU_ENDPOINT', '/mahasiswa-baru'),
        'payment_status_endpoint' => env('SIMAK_PAYMENT_STATUS_ENDPOINT', '/payment-status'),
        'prodi_endpoint' => env('SIMAK_PRODI_ENDPOINT', '/prodi'),
        'kurikulum_endpoint' => env('SIMAK_KURIKULUM_ENDPOINT', '/kurikulum'),
        'bill_code' => env('SIMAK_BILL_CODE', '99'),
        'bill_code_ukt' => env('SIMAK_BILL_CODE_UKT', '98'),
        'sync_tahun' => env('SIMAK_SYNC_TAHUN', ''),
        'timeout' => (int) env('SIMAK_TIMEOUT', 30),
        'verify_tls' => env('SIMAK_VERIFY_TLS'),
    ],

];
