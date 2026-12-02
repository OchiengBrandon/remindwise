<?php

declare(strict_types=1);

/*
| Remindwise bootstrap/infra configuration. Business behaviour lives in the database
| (Settings service) — these are framework wiring values and fallback defaults only.
*/

return [
    // vps = Redis + Horizon + Reverb + Browsershot; shared = cPanel (database queue/cache, polling, dompdf)
    'runtime_mode' => env('REMINDWISE_RUNTIME_MODE', 'shared'),

    // Optional bootstrap secret for FTP-only cPanel deploys (spec 24 §5). Empty = endpoint disabled.
    'deploy_hook_token' => env('DEPLOY_HOOK_TOKEN'),

    'sentry_dsn' => env('SENTRY_DSN'),

    // Fallback only: the effective polling interval is the `notifications.live_poll_seconds` setting.
    'live' => [
        'poll_seconds_fallback' => 15,
    ],

    // Fallbacks for platform settings (platform.default_business_type, localisation defaults).
    'platform' => [
        'default_business_type' => 'generic',
        'default_timezone' => 'Africa/Nairobi',
        'default_currency' => 'KES',
    ],

    // Fallbacks for the platform settings `tenancy.resolution_mode` and `platform.root_domain`.
    'tenancy' => [
        'resolution_mode' => 'path',
        'root_domain' => null,
        'path_prefix' => 't',
        // Subdomain labels that never identify a tenant.
        'reserved_slugs' => ['www', 'app', 'api', 'admin', 'platform', 'mail', 'static', 'assets', 'status', 'help', 'docs'],
        // Global (non-tenant) paths that are never rewritten when a tenant host is detected.
        'host_passthrough_paths' => [
            'up', 'health', 'build', 'storage', 'login', 'logout', 'two-factor-challenge', 'forgot-password',
            'reset-password', 'user', 'settings', 'platform', 'webhooks', 'hooks', 'api', 'l', 'u', 'e', 'book',
            'f', '_ops', '.well-known', 'passkeys', 'invitations', 'workspaces', 'dev',
        ],
    ],

    // Fallbacks for the `security.*` settings (spec 02 §6).
    'security' => [
        'login_max_attempts' => 5,
        'login_decay_seconds' => 60,
        'password' => [
            'min_length' => 10,
            'require_mixed' => true,
            'require_numbers' => true,
            'require_symbols' => false,
            'uncompromised' => false,
        ],
        'session_lifetime_minutes' => 120,
        'require_2fa_roles' => [],
        'invitation_ttl_hours' => 168,
        'impersonation_max_minutes' => 60,
    ],

    // How often (minutes) membership last_active_at is refreshed — avoids a write per request.
    'activity_touch_minutes' => 5,

    // Fallbacks for the `branding.*` settings (spec 02 §6).
    'branding' => [
        'primary_color' => '#0EA5E9',
        'accent_color' => '#8B5CF6',
        'radius' => 12,
        'font_family' => 'Inter',
        'density' => 'comfortable',
        'dark_mode_default' => 'system',
    ],

    // Fallbacks for the map settings used by location pickers (tile server is replaceable).
    'map' => [
        'tile_url' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
        'attribution' => '&copy; OpenStreetMap contributors',
        'default_center' => ['lat' => 0.0236, 'lng' => 37.9062],
    ],

    // UI languages with lang/*.json files (tenant default + secondary come from localisation settings).
    'locales' => ['en', 'sw'],

    // Environments where the /dev/components gallery is served.
    'dev_gallery_environments' => ['local', 'staging', 'testing'],

    // Chrome binary for Browsershot (vps PDFs) — infra path, e.g. $CHROME_PATH in cloud sessions.
    'chrome_path' => env('CHROME_PATH'),
];
