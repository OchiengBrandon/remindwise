<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Settings\Contracts\SettingStore;
use App\Domain\Settings\Features\SettingsFeatureDriver;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Services\SettingsService;
use App\Domain\Settings\Support\CachedSettingStore;
use App\Domain\Settings\Support\DatabaseSettingStore;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Runtime\RuntimeMode;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Laravel\Pennant\Feature;

class SettingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Per request/job: the cached store's in-memory copy never outlives one unit of work.
        $this->app->scoped(SettingStore::class, static fn (Application $app): SettingStore => new CachedSettingStore(
            new DatabaseSettingStore,
            $app->make(CacheRepository::class),
            RuntimeMode::current(),
            config()->integer('remindwise.settings.cache_ttl_seconds'),
        ));
        // Scoped: the per-request context (user, branch) never leaks into the next request or job.
        $this->app->scoped(SettingsService::class);
    }

    public function boot(): void
    {
        // Pennant rebinds the creator to its manager, so this closure must not be static.
        Feature::extend('settings', fn (): SettingsFeatureDriver => new SettingsFeatureDriver);
        // Features belong to the workspace, not the person (spec 02 §4).
        Feature::resolveScopeUsing(static fn (): ?Tenant => resolve(CurrentTenant::class)->get());

        // Definition edits (seeders, platform owner) invalidate the cached catalogue everywhere.
        $flush = static function (): void {
            resolve(SettingStore::class)->flushDefinitions();
        };
        SettingDefinition::saved($flush);
        SettingDefinition::deleted($flush);
    }
}
