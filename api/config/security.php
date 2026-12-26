<?php

declare(strict_types=1);

/*
 * SEC-4 (Srini, 26 Dec 2026): attack detection, blocking and alerts.
 * Requests through Cloudflare carry the visitor's real address (see App\Security\TrustedProxies), so rate limits,
 * blocks and evidence stamps use the visitor's IP.
 */
return [
    // Never blocked (your office, monitoring). Comma-separated addresses.
    'allow_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('SECURITY_ALLOW_IPS', ''))))),

    'rules' => [
        // Many wrong sign-ins from one address in 10 minutes: blocked for an hour. A whole class behind one school
        // address can mistype at the start of a lesson, so the line is well above that (each account has its own lock).
        'login_failed' => ['max' => (int) env('SECURITY_LOGIN_FAILED_MAX', 50), 'minutes' => 10, 'block_minutes' => 60],
        // Many "not found" answers (404, 405) from one address in 5 minutes: scanning; blocked for an hour. Signed-out and
        // not-allowed answers (401, 403) are not counted: a school's shared address would trip it with expired sign-ins.
        'refused' => ['max' => (int) env('SECURITY_REFUSED_MAX', 120), 'minutes' => 5, 'block_minutes' => 60],
        // Asking for well-known attack paths (/.env, /wp-login.php …): blocked for a day at once.
        'trap' => ['block_minutes' => 1440],
        // SEC-5: refused uploads (programs, disguised files, macros, viruses) from one address: blocked for an hour.
        'bad_upload' => ['max' => 10, 'minutes' => 10, 'block_minutes' => 60],
        'virus' => ['max' => 3, 'minutes' => 60, 'block_minutes' => 240],
    ],

    // Sign-ins from a new country; two countries within this many minutes is "impossible travel".
    'travel_minutes' => 120,

    // SEC-5: the virus scanner (ClamAV's clamd). Empty host: content checks only. Set but not answering: uploads are
    // refused with "try again in a minute" (fail closed) and HQ is told.
    'clamav' => [
        'host' => (string) env('CLAMAV_HOST', ''),
        'port' => (int) env('CLAMAV_PORT', 3310),
        'timeout' => (int) env('CLAMAV_TIMEOUT', 10),
        'max_bytes' => (int) env('CLAMAV_MAX_BYTES', 100 * 1024 * 1024),
    ],
];
