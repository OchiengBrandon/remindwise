<?php

declare(strict_types=1);

namespace App\Domain\Ops\Checks;

use App\Domain\Ops\Contracts\HealthCheck;
use App\Domain\Ops\Support\HealthResult;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

final class CacheCheck implements HealthCheck
{
    public function key(): string
    {
        return 'cache';
    }

    public function label(): string
    {
        return __('Cache');
    }

    public function run(): HealthResult
    {
        $key = 'health:'.Str::ulid();
        $store = config()->string('cache.default');

        try {
            Cache::put($key, 'ok', 60);
            $read = Cache::pull($key);
        } catch (Throwable $e) {
            return HealthResult::failing(__('The cache store is unavailable.'), ['store' => $store, 'error' => $e->getMessage()]);
        }

        return $read === 'ok'
            ? HealthResult::ok(__('Read and write succeeded.'), ['store' => $store])
            : HealthResult::failing(__('The cache did not return the value it stored.'), ['store' => $store]);
    }
}
