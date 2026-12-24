<?php

return [
    'demo_mode' => (bool) env('APP_DEMO_MODE', false),
    'support_email' => env('APP_SUPPORT_EMAIL', 'support@example.test'),

    /*
    |--------------------------------------------------------------------------
    | System identity
    |--------------------------------------------------------------------------
    |
    | The platform is the Realtime Election Intelligence Tracking
    | System (REITS). Branding is centralised here so every surface
    | (public site, console, mail) stays consistent.
    |
    */
    'brand' => [
        'name' => 'Realtime Election Intelligence Tracking System',
        'short_name' => 'REITS',
        'acronym' => 'REITS',
        'party' => 'All Progressives Congress',
        'party_acronym' => 'APC',
        'tagline' => 'Realtime election intelligence tracking for Nigeria',
        'logo' => '/reits.svg',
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
