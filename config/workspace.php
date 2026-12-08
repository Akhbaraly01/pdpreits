<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Workspace landings
    |--------------------------------------------------------------------------
    |
    | Each role maps to its console landing path. The first match in
    | landing_priority wins. Roles not listed land on /admin/dashboard.
    |
    */

    'landings' => [
        'super_admin' => '/admin/dashboard',
        'admin' => '/admin/dashboard',
        'party_admin' => '/admin/dashboard',
        'analyst_admin' => '/admin/analytics',
        'state_admin' => '/admin/states',
        'lga_admin' => '/admin/lgas',
        'situation_room_admin' => '/situation-room',
        'super_agent' => '/submission/create',
        'agent' => '/submission/create',
        'viewer' => '/admin/dashboard',
    ],

    /*
    |--------------------------------------------------------------------------
    | Landing priority order
    |--------------------------------------------------------------------------
    */

    'landing_priority' => [
        'super_admin',
        'admin',
        'analyst_admin',
        'party_admin',
        'state_admin',
        'lga_admin',
        'situation_room_admin',
        'super_agent',
        'agent',
        'viewer',
    ],

    /*
    |--------------------------------------------------------------------------
    | Console role sets
    |--------------------------------------------------------------------------
    */

    'admin_console_roles' => [
        'super_admin', 'admin', 'party_admin', 'analyst_admin', 'state_admin',
        'lga_admin', 'situation_room_admin', 'super_agent', 'agent', 'viewer',
    ],

    'provider_console_roles' => [],

    'vendor_console_roles' => [],

    /*
    |--------------------------------------------------------------------------
    | Global permissions (grant national/unrestricted scope)
    |--------------------------------------------------------------------------
    */

    'global_permissions' => [
        'state_summary.state_summary.view',
        'results.results.view',
        'analytics.analytics.view',
    ],

];
