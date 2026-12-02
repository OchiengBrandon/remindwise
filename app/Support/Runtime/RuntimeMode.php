<?php

declare(strict_types=1);

namespace App\Support\Runtime;

/**
 * Where Remindwise runs. Feature code never branches on this — only service providers
 * and bindings do (spec 20 §3), so the same feature code works on cPanel and on a VPS.
 */
enum RuntimeMode: string
{
    case Vps = 'vps';
    case Shared = 'shared';

    public static function current(): self
    {
        $configured = config('remindwise.runtime_mode');

        return self::tryFrom(is_string($configured) ? $configured : '') ?? self::Shared;
    }

    public function queueConnection(): string
    {
        return match ($this) {
            self::Vps => 'redis',
            self::Shared => 'database',
        };
    }

    public function cacheStore(): string
    {
        return match ($this) {
            self::Vps => 'redis',
            self::Shared => 'database',
        };
    }

    public function liveTransport(): LiveTransport
    {
        return match ($this) {
            self::Vps => LiveTransport::Reverb,
            self::Shared => LiveTransport::Polling,
        };
    }

    public function pdfDriver(): string
    {
        return match ($this) {
            self::Vps => 'browsershot',
            self::Shared => 'dompdf',
        };
    }

    /** Long-running workers (Horizon, Reverb) are only available with a process supervisor. */
    public function hasLongRunningWorkers(): bool
    {
        return $this === self::Vps;
    }

    /** Tagged cache flushes need Redis; shared mode uses versioned keys instead (spec 02 §3). */
    public function supportsCacheTags(): bool
    {
        return $this === self::Vps;
    }
}
