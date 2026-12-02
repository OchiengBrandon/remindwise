<?php

declare(strict_types=1);

/*
| Feature flags (spec 02 §4) are `features.*` settings at tenant scope, limited by the tenant's
| plan. The `settings` driver is registered in SettingsServiceProvider.
*/

return [
    'default' => 'settings',

    'stores' => [
        'settings' => [
            'driver' => 'settings',
        ],

        // Used by tests that need an isolated in-memory store.
        'array' => [
            'driver' => 'array',
        ],
    ],
];
