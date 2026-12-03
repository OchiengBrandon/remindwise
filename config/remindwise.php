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
        'default_country' => 'KE',
    ],

    // Fallbacks for the platform settings `tenancy.resolution_mode` and `platform.root_domain`.
    'tenancy' => [
        'resolution_mode' => 'path',
        'root_domain' => null,
        'path_prefix' => 't',
        // Custom-domain ownership proof: TXT record `<host_prefix>.<domain>` = `<value_prefix>-verification=<token>`.
        'domain_verification' => ['host_prefix' => '_domain-verify', 'value_prefix' => 'domain'],
        // Subdomain labels that never identify a tenant.
        'reserved_slugs' => ['www', 'app', 'api', 'admin', 'platform', 'mail', 'static', 'assets', 'status', 'help', 'docs'],
        // Global (non-tenant) paths that are never rewritten when a tenant host is detected.
        'host_passthrough_paths' => [
            'up', 'health', 'build', 'storage', 'login', 'logout', 'two-factor-challenge', 'forgot-password',
            'reset-password', 'user', 'settings', 'platform', 'webhooks', 'hooks', 'api', 'l', 'u', 'e', 'book',
            'f', 'files', '_ops', '.well-known', 'passkeys', 'invitations', 'workspaces', 'dev',
            'manifest.webmanifest', 'sw.js', 'offline',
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

    // Server requirements checked by `remindwise:doctor` (spec 24 §1). Infra wiring, not business data.
    'requirements' => [
        'php' => '8.3.0',
        // Each entry is satisfied by any one of the listed extensions.
        'extensions' => [
            ['bcmath'], ['ctype'], ['curl'], ['dom'], ['fileinfo'], ['gd', 'imagick'], ['intl'], ['json'],
            ['mbstring'], ['openssl'], ['pdo_mysql', 'pdo_pgsql'], ['sodium'], ['tokenizer'], ['xml'], ['zip'], ['exif'],
        ],
        'memory_limit_mb' => 256,
        'upload_max_filesize_mb' => 20,
        'max_execution_seconds' => 60,
        'databases' => ['mysql' => '8.0.0', 'mariadb' => '10.6.0', 'pgsql' => '16.0'],
        'writable' => ['storage/app', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'],
    ],

    // Settings cache (spec 02 §3): lifetime of cached scope maps and definitions. Writes bust it.
    'settings' => [
        'cache_ttl_seconds' => 86400,
    ],

    // Queue names in priority order (spec 20 §3). Engine wiring, not business data.
    'queues' => ['critical', 'workflows', 'sms', 'email', 'default', 'integrations', 'imports', 'reports'],

    // Fallbacks for the `ops.*` platform settings (System Health thresholds, shared-mode worker).
    'ops' => [
        'heartbeat_stale_minutes' => 3,
        'queue_lag_warning_seconds' => 120,
        'queue_lag_failing_seconds' => 600,
        'failed_jobs_window_hours' => 24,
        'failed_jobs_warning' => 1,
        'failed_jobs_failing' => 50,
        'failed_jobs_retention_hours' => 720,
        'batches_retention_hours' => 48,
        'disk_free_warning_percent' => 10,
        'shared_worker_max_time' => 50,
        'shared_worker_tries' => 3,
        // Deploy hook (spec 24 §5): optional IP/CIDR allowlist (empty = any), CLI PHP for release
        // commands (null = auto-detect), deploy root (null = derived from releases/<id>).
        'deploy_hook_ips' => [],
        'php_cli_binary' => null,
        'deploy_root' => null,
        'deploy_timeout_seconds' => 540,
        // Cache lifetime for public files served by the storage fallback route.
        'storage_cache_seconds' => 86400,
        // Bearer token accepted by /health for uptime checks and deploys; falls back to deploy_hook_token.
        'health_token' => null,
    ],

    // How often (minutes) membership last_active_at is refreshed — avoids a write per request.
    'activity_touch_minutes' => 5,

    // Fallbacks for the `branding.*` settings (spec 02 §6).
    'branding' => [
        'primary_color' => '#00897B',
        'accent_color' => '#E0A526',
        'radius' => 16,
        'font_family' => 'Inter',
        'heading_font' => 'Oswald',
        'density' => 'comfortable',
        'dark_mode_default' => 'light',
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
