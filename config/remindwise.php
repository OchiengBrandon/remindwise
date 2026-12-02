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

    // Chrome binary for Browsershot (vps PDFs) — infra path, e.g. $CHROME_PATH in cloud sessions.
    'chrome_path' => env('CHROME_PATH'),
];
