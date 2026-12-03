<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Support;

use App\Domain\Integrations\Events\IntegrationFailed;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Illuminate\Support\Facades\Cache;

/**
 * Success/failure bookkeeping and the circuit breaker (spec 13 §3): after N failures in a row the
 * connection turns `error`, staff are told once, and calls pause for the cool-down.
 */
final readonly class ConnectionHealth
{
    public function __construct(private Clock $clock) {}

    public function isOpen(IntegrationConnection $connection): bool
    {
        return Cache::has($this->key($connection));
    }

    public function succeeded(IntegrationConnection $connection): void
    {
        $connection->forceFill([
            'last_success_at' => $this->clock->now(),
            'consecutive_failures' => 0,
            'status' => $connection->status === IntegrationConnection::ERROR ? IntegrationConnection::CONNECTED : $connection->status,
        ])->saveQuietly();
        Cache::forget($this->key($connection));
    }

    public function failed(IntegrationConnection $connection, string $error): void
    {
        $failures = $connection->consecutive_failures + 1;
        $threshold = Settings::get('integrations.circuit.failure_threshold')->int();
        $tripped = $failures >= $threshold && $connection->status !== IntegrationConnection::ERROR;
        $connection->forceFill([
            'consecutive_failures' => $failures,
            'last_error' => mb_substr($error, 0, 1000),
            'last_error_at' => $this->clock->now(),
            'status' => $failures >= $threshold && $connection->isLive() ? IntegrationConnection::ERROR : $connection->status,
        ])->saveQuietly();

        if ($failures >= $threshold) {
            Cache::put($this->key($connection), true, Settings::get('integrations.circuit.cooldown_seconds')->int());
        }
        if ($tripped) {
            event(new IntegrationFailed($connection, $error));
        }
    }

    private function key(IntegrationConnection $connection): string
    {
        return 'integrations:circuit:'.$connection->id;
    }
}
