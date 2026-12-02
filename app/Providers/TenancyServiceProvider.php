<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Tenancy\Contracts\TenancyResolutionSettings;
use App\Domain\Tenancy\Support\ConfigTenancyResolutionSettings;
use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Support\ServiceProvider;

class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CurrentTenant::class);
        $this->app->singletonIf(TenancyResolutionSettings::class, ConfigTenancyResolutionSettings::class);
    }
}
