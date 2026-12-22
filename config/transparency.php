<?php

return [
    'demo_mode' => (bool) env('APP_DEMO_MODE', false),
    'support_email' => env('APP_SUPPORT_EMAIL', 'support@example.test'),

    /*
    |--------------------------------------------------------------------------
    | System identity
    |--------------------------------------------------------------------------
    |
    | The platform is the APM Realtime Election Intelligence Tracking
    | System. Party fields below identify the deploying party (Allied
    | Peoples Movement, APM) for legal and disclosure surfaces. Branding
    | is centralised here so every surface (public site, console, mail)
    | stays consistent.
    |
    */
    'brand' => [
        'name' => 'APM Realtime Election Intelligence Tracking System',
        'short_name' => 'APM REITS',
        'acronym' => 'APM REITS',
        'party' => 'Allied Peoples Movement',
        'party_acronym' => 'APM',
        'tagline' => 'Realtime election intelligence tracking for Nigeria',
        'logo' => '/apm-reits.svg',
    ],

    /*
    |--------------------------------------------------------------------------
    | Hierarchy contact chain
    |--------------------------------------------------------------------------
    |
    | Each level (state / LGA / ward / polling unit) exposes the phone number
    | of its head so subordinates can escalate instantly. Heads are resolved
    | from user assignments rather than duplicated on the geography tables.
    |
    */
    'hierarchy' => [
        'levels' => ['state', 'lga', 'ward', 'polling_unit'],
        'roles' => [
            'state' => 'state_admin',
            'lga' => 'lga_admin',
            'ward' => 'super_agent',
            'polling_unit' => 'agent',
        ],
    ],
];
