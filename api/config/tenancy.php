<?php

declare(strict_types=1);

return [

    /*
    | The platform's own domain. Tenants get <slug>.<platform_domain> automatically and can
    | add verified custom domains (e.g. learn.ubuntuskills.co.za).
    */
    'platform_domain' => env('PLATFORM_DOMAIN', 'simuwork.test'),

    /*
    | W7: the platform's own landing page (the bare domain and www.). Who "Book a demo" reaches, an optional
    | WhatsApp number, and the academy whose simulator taster the page links to (its sub-domain name; empty =
    | the first academy with a published website and taster).
    */
    'contact_email' => env('PLATFORM_CONTACT_EMAIL') ?: (env('ALERT_EMAIL') ?: env('ACME_EMAIL')),
    'whatsapp' => env('PLATFORM_WHATSAPP'),
    'showcase' => env('PLATFORM_SHOWCASE'),

    /*
    | Sub-domains that belong to the platform itself and can never be a tenant slug.
    */
    'reserved_subdomains' => [
        'www', 'admin', 'api', 'app', 'review', 'verify', 'status', 'docs', 'help', 'support',
        'mail', 'email', 'cdn', 'static', 'assets', 'tenants', 'auth', 'login', 'billing',
    ],

    /*
    | Custom domains must publish this TXT record before they are used, proving ownership:
    |   _simuwork-verify.<host>  TXT  <verification token>
    */
    'verification_record_prefix' => '_simuwork-verify',

    /*
    | Mobile apps and the platform API host identify the tenant with this header.
    */
    'header' => 'X-Tenant',
];
