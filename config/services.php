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

    // API SIKEU (aplikasi keuangan: cutoff & pembanding versi jurnal) — baca saja, kontrak sama dengan sirus-php82;
    // dimuat hanya bila jwt_secret terisi (≥ 32 karakter). Lihat docs/api-sikeu.md.
    'sikeu' => [
        // Host khusus API SIKEU (tanpa http:// dan port). Kosong = /api/sikeu dilayani di host siklik biasa.
        // Disarankan diisi bila host siklik terbuka ke internet (API antrean BPJS di /api ikut host yang sama).
        'host' => env('SIKEU_API_HOST'),
        // Akun API = user di tabel users siklik dengan role ini (dibuat lewat `php artisan sikeu-api:akun`).
        'role' => env('SIKEU_API_ROLE', 'Api Sikeu'),
        'jwt_secret' => env('SIKEU_API_JWT_SECRET'),
        'token_ttl' => (int) env('SIKEU_API_TOKEN_TTL', 3600),
        'ip_whitelist' => env('SIKEU_API_IP_WHITELIST', ''),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
