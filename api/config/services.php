<?php

declare(strict_types=1);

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

    // Course Studio AI drafting (Sprint 4.2). Programme content only; never learner data.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY', ''),
        'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-5-5'),
        'url' => env('ANTHROPIC_URL', 'https://api.anthropic.com'),
        // U4-1: for the cost estimate before "Generate missing" (an estimate: set the real prices and rate here).
        'price_in_usd_per_mtok' => (float) env('ANTHROPIC_PRICE_IN', 3),
        'price_out_usd_per_mtok' => (float) env('ANTHROPIC_PRICE_OUT', 15),
        'usd_zar' => (float) env('USD_ZAR', 18.5),
    ],

    // U6-4: the presenter-video price per minute (USD), for the plan's cost estimate. Unset: the plan shows minutes only.
    // U7-3c: the live Home Affairs ID check (an add-on). Off until HQ chooses a verification service and adds its key.
    'home_affairs' => [
        'provider' => env('HOME_AFFAIRS_PROVIDER'),
        'key' => env('HOME_AFFAIRS_KEY'),
    ],

    'heygen' => [
        'usd_per_minute' => env('HEYGEN_USD_PER_MINUTE'),
    ],

    // P2c: the code runner (runner/), on the internal sandbox network. Never reachable from the internet.
    'runner' => [
        'url' => env('RUNNER_URL', 'http://127.0.0.1:8080'),
        'token' => env('RUNNER_TOKEN', ''),
    ],

];
