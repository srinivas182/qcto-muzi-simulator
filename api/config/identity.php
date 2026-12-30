<?php

declare(strict_types=1);

return [

    // One-time codes for mobile sign-in and invitations.
    'otp' => [
        'length' => 6,
        'ttl_minutes' => 10,
        'max_attempts' => 5,
        'max_sends_per_window' => 3,
        'send_window_minutes' => 10,
        // Tried in order; the next channel is used if one fails.
        'channels' => array_filter(explode(',', (string) env('OTP_CHANNELS', 'whatsapp,sms'))),
        // Test mode (test servers only): every one-time code is this number, nothing is sent by SMS or WhatsApp,
        // and each screen that asks for a code shows it. Leave empty on a live server.
        'test_code' => env('OTP_TEST_CODE'),
    ],

    'tokens' => [
        'web_days' => 7,
        'mobile_days' => 60,
    ],

    // SEC-3: a sign-in left unused ends by itself. HQ staff and academy managers: 2 hours; other staff: 12 hours;
    // learners: 14 days (their phones). Any request keeps it alive.
    'idle' => [
        'privileged_minutes' => (int) env('IDLE_PRIVILEGED_MINUTES', 120),
        'staff_minutes' => (int) env('IDLE_STAFF_MINUTES', 720),
        'learner_days' => (int) env('IDLE_LEARNER_DAYS', 14),
    ],

    // SEC-3: risky actions ask "confirm it's you" if the last confirmation is older than this.
    'confirm_minutes' => (int) env('CONFIRM_MINUTES', 15),

    // SEC-1a: where "This wasn't me" reports go (HQ security). Empty = no email.
    'security_alert_email' => env('SECURITY_ALERT_EMAIL', ''),

    // SEC-1a: refuse passwords found in public data leaks (Have I Been Pwned, k-anonymity). Off in tests.
    'breached_password_check' => (bool) env('BREACHED_PASSWORD_CHECK', true),

    'two_factor' => [
        'issuer' => env('APP_NAME', 'SimuWork'),
        'challenge_ttl_minutes' => 5,
        'recovery_codes' => 8,
    ],

    'invitations' => [
        'ttl_days' => 14,
    ],

    'password_reset' => [
        'ttl_minutes' => 60,
    ],

    /*
    | POPIA consents. Bump a version to ask everyone again at their next sign-in.
    */
    // RealEmail: check that an email's domain can receive mail (DNS). Off in tests (no network).
    'email_dns' => (bool) env('EMAIL_DNS_CHECK', true),

    'consents' => [
        'terms' => '2026-11',
        'popia_processing' => '2026-11',
    ],

    /*
    | Consents asked only when a feature needs them (never at sign-in), e.g. the attendance check-in selfie.
    */
    'optional_consents' => [
        'attendance_selfie' => '2026-12',
    ],

    /*
    | Message delivery. 'log' writes to the application log (development and tests).
    */
    'messaging' => [
        'driver_override' => env('MESSAGING_DRIVER'), // e.g. "log" in development
        'whatsapp' => [
            'token' => env('WHATSAPP_TOKEN'),
            'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
            'otp_template' => env('WHATSAPP_OTP_TEMPLATE', 'login_code'),
            'reminder_template' => env('WHATSAPP_REMINDER_TEMPLATE'), // approved utility template with one body parameter
            'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),
        ],
        'sms' => [
            'provider' => 'clickatell',
            'api_key' => env('CLICKATELL_API_KEY'),
        ],
    ],
    // Test servers only: keep what would be sent by SMS/WhatsApp/email in the Test outbox (also on with OTP_TEST_CODE).
    'test_outbox' => (bool) env('TEST_OUTBOX', false),
];
