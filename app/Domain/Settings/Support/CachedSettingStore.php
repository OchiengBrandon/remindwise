<?php

declare(strict_types=1);

namespace App\Domain\Settings\Support;

use App\Domain\Settings\Contracts\SettingStore;
use App\Domain\Settings\Models\SettingDefinition;
use App\Support\Runtime\RuntimeMode;
use Closure;
use Illuminate\Cache\TaggableStore;
use Illuminate\Contracts\Cache\Repository;

/**
 * Cache in front of the database store (spec 02 §3):
 *  - vps: tagged entries per scope (`settings`, `settings:{scope}`), flushed on write;
 *  - shared (and any store without tags): versioned keys `settings:v{n}:{scope}`, where a write
 *    bumps n so every process reads fresh data on its next lookup.
 * Bound per request/job, so the in-memory copy never outlives one unit of work.
 */
final class CachedSettingStore implements SettingStore
{
    private const string PREFIX = 'settings';

    /** @var array<string, SettingDefinition>|null */
    private ?array $definitions = null;

    private readonly bool $tagged;

    public function __construct(
        private readonly SettingStore $inner,
        private readonly Repository $cache,
        RuntimeMode $mode,
        private readonly int $ttl,
    ) {
        $this->tagged = $mode === RuntimeMode::Vps && $cache->getStore() instanceof TaggableStore;
    }

    public function definitions(): array
    {
        // Cached as raw attribute arrays (caches never unserialize objects), rehydrated per request.
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $rows = $this->remember('definitions', fn (): array => array_map(
            static fn (SettingDefinition $d): array => $d->getAttributes(),
            $this->inner->definitions(),
        ));

        $definitions = [];
        foreach ($rows as $key => $attributes) {
            if (is_array($attributes)) {
                $definitions[$key] = (new SettingDefinition)->newFromBuilder($attributes);
            }
        }

        return $this->definitions = $definitions;
    }

    public function values(Scope $scope): array
    {
        return $this->remember($scope->key(), fn (): array => $this->inner->values($scope));
    }

    public function put(string $key, Scope $scope, mixed $raw, ?string $updatedBy): void
    {
        $this->inner->put($key, $scope, $raw, $updatedBy);
        $this->bust($scope->key());
    }

    public function forget(string $key, Scope $scope): void
    {
        $this->inner->forget($key, $scope);
        $this->bust($scope->key());
    }

    public function flushDefinitions(): void
    {
        $this->definitions = null;
        $this->bust('definitions');
    }

    public function usesTags(): bool
    {
        return $this->tagged;
    }

    /**
     * @param  Closure(): array<string, mixed>  $load
     * @return array<string, mixed>
     */
    private function remember(string $part, Closure $load): array
    {
        $value = $this->tagged
            ? $this->cache->tags([self::PREFIX, self::PREFIX.':'.$part])->remember(self::PREFIX.':'.$part, $this->ttl, $load)
            : $this->cache->remember(self::PREFIX.':v'.$this->version($part).':'.$part, $this->ttl, $load);

        return is_array($value) ? $value : $load();
    }

    private function bust(string $part): void
    {
        if ($this->tagged) {
            $this->cache->tags([self::PREFIX.':'.$part])->flush();

            return;
        }

        $versionKey = self::PREFIX.':version:'.$part;
        if (! $this->cache->has($versionKey)) {
            $this->cache->forever($versionKey, 1);
        }
        $this->cache->increment($versionKey);
    }

    private function version(string $part): int
    {
        $value = $this->cache->get(self::PREFIX.':version:'.$part);

        return is_numeric($value) ? (int) $value : 1;
    }
}
