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

    /*
    | Machine translation of company content: "deepl" (needs DEEPL_KEY),
    | "fake" (local dev, prefixes "[DE] ") or "null" (off).
    */
    'translation' => [
        'driver' => env('TRANSLATION_DRIVER', 'null'),
    ],

    'deepl' => [
        'key' => env('DEEPL_KEY'),
    ],

    'meilisearch' => [
        'host' => env('MEILISEARCH_HOST', 'http://meilisearch:7700'),
        'key' => env('MEILISEARCH_KEY'),
    ],

    /*
    | Shared secret the Next.js server sends as X-Frontend-Key when it renders
    | public pages. Those requests carry the frontend server's IP, not the
    | visitor's, so they skip the per-IP limit on public reads. Set the same
    | random value (e.g. `openssl rand -hex 32`) in both apps.
    */
    'frontend' => [
        'key' => env('FRONTEND_API_KEY'),
    ],

];
