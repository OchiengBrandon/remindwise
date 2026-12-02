<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Settings\Contracts\SettingStore;
use App\Domain\Settings\Services\SettingsService;
use App\Domain\Settings\Support\DatabaseSettingStore;
use Illuminate\Support\ServiceProvider;

class SettingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingStore::class, DatabaseSettingStore::class);
        // Scoped: the per-request context (user, branch) never leaks into the next request or job.
        $this->app->scoped(SettingsService::class);
    }
}
