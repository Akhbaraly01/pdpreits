<?php

return [
    'demo_mode' => (bool) env('APP_DEMO_MODE', false),
    'support_email' => env('APP_SUPPORT_EMAIL', 'support@example.test'),

    /*
    |--------------------------------------------------------------------------
    | System identity
    |--------------------------------------------------------------------------
    |
    | The platform is deployed by the Peoples Redemption Party (PRP) as an
    | independent election intelligence system. Branding is centralised here
    | so every surface (public site, console, mail) stays consistent.
    |
    */
    'brand' => [
        'name' => 'PRP Independent Election Intelligence System',
        'short_name' => 'PRPIEIS',
        'acronym' => 'PRPIEIS',
        'party' => 'Peoples Redemption Party',
        'party_acronym' => 'PRP',
        'tagline' => 'Independent election intelligence for Nigeria',
        'logo' => '/prp-logo.svg',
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
