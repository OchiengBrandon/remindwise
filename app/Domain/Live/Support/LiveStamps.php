<?php

declare(strict_types=1);

namespace App\Domain\Live\Support;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Str;

/**
 * Change stamps for live screens (spec 23 §7). Whenever something a screen shows changes (a message
 * status, a reply, a notification), its channel gets a new stamp. Open pages ask for the stamps every
 * few seconds — one small cache read — and reload their data only when a stamp moved. Works the same
 * on shared hosting (no websockets) and on a VPS.
 */
final class LiveStamps
{
    /** Workspace-wide channels a page may follow. */
    public const array TENANT_CHANNELS = ['messages', 'inbox', 'balance'];

    /** Per-user channels. */
    public const array USER_CHANNELS = ['notifications'];

    /** @var array<string, float> key => last write in this process (bulk work writes once per second at most) */
    private array $recent = [];

    /** @var array<string, true> keys changed again within that second, written by flush() */
    private array $pending = [];

    public function __construct(private readonly Repository $cache) {}

    public function bumpTenant(?string $tenantId, string $channel): void
    {
        if ($tenantId !== null && in_array($channel, self::TENANT_CHANNELS, true)) {
            $this->bump("live:t:{$tenantId}:{$channel}");
        }
    }

    public function bumpUser(int|string|null $userId, string $channel): void
    {
        if ($userId !== null && in_array($channel, self::USER_CHANNELS, true)) {
            $this->bump("live:u:{$userId}:{$channel}");
        }
    }

    /**
     * @param  list<string>  $channels
     * @return array<string, string> channel => stamp ('' until the first change)
     */
    public function stamps(string $tenantId, int|string $userId, array $channels): array
    {
        $out = [];
        foreach ($channels as $channel) {
            $key = match (true) {
                in_array($channel, self::TENANT_CHANNELS, true) => "live:t:{$tenantId}:{$channel}",
                in_array($channel, self::USER_CHANNELS, true) => "live:u:{$userId}:{$channel}",
                default => null,
            };
            if ($key !== null) {
                $value = $this->cache->get($key);
                $out[$channel] = is_string($value) ? $value : '';
            }
        }

        return $out;
    }

    /** Writes changes held back by the once-a-second limit; runs after each request, job and command. */
    public function flush(): void
    {
        foreach (array_keys($this->pending) as $key) {
            $this->write($key);
        }
        $this->pending = [];
    }

    private function bump(string $key): void
    {
        if (isset($this->recent[$key]) && microtime(true) - $this->recent[$key] < 1.0) {
            $this->pending[$key] = true;

            return;
        }
        unset($this->pending[$key]);
        $this->write($key);
    }

    private function write(string $key): void
    {
        $this->recent[$key] = microtime(true);
        $this->cache->forever($key, (string) Str::ulid());
    }
}
