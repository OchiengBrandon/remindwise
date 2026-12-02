<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Tenancy\Contracts\DnsResolver;
use App\Domain\Tenancy\Contracts\TenancyResolutionSettings;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\ConfigTenancyResolutionSettings;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Domain\Tenancy\Support\NativeDnsResolver;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\ServiceProvider;

class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CurrentTenant::class);
        $this->app->singletonIf(TenancyResolutionSettings::class, ConfigTenancyResolutionSettings::class);
        $this->app->singletonIf(DnsResolver::class, NativeDnsResolver::class);
    }

    public function boot(): void
    {
        // Every log line and every job dispatched from here carries the active tenant id.
        $this->app->make(CurrentTenant::class)->onChange(static function (?Tenant $tenant): void {
            if ($tenant instanceof Tenant) {
                Context::add('tenant_id', $tenant->getKey());
            } else {
                Context::forget('tenant_id');
            }
        });
    }
}
