<?php

declare(strict_types=1);

/*
 * PUSH-1: web push (notifications with the page closed, no app). The key pair is made on the server by
 * `./deploy.sh update` when missing and never printed; without it, notifications are simply off.
 */
return [
    'vapid' => [
        'public_key' => (string) env('VAPID_PUBLIC_KEY', ''),
        'private_key' => (string) env('VAPID_PRIVATE_KEY', ''),
        'subject' => (string) env('VAPID_SUBJECT', 'mailto:support@mayuraconsultancy.com'),
    ],

    // We only ever send to the browsers' own push services: any other address is refused (no request forgery).
    'hosts' => ['fcm.googleapis.com', 'android.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com', '*.push.apple.com', '*.notify.windows.com'],

    // WhatsApp fallback: an approved Meta template with one URL button whose dynamic part is the answer link's path.
    'whatsapp_template' => (string) env('WHATSAPP_ATTENDANCE_TEMPLATE', ''),
];
