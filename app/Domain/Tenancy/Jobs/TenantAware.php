<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Jobs;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use Closure;
use Illuminate\Support\Facades\Context;

/**
 * Job middleware restoring the tenant a job was dispatched under (CLAUDE.md §4).
 *
 * The tenant id travels in the job's Laravel Context (hydrated automatically by the queue),
 * or an explicit `tenantId` property. Jobs dispatched without a tenant run without one.
 * A job whose tenant has been deleted is failed instead of running against no tenant.
 */
final class TenantAware
{
    public function handle(object $job, Closure $next): mixed
    {
        $tenantId = $this->tenantIdFor($job);

        if ($tenantId === null) {
            return $next($job);
        }

        $current = resolve(CurrentTenant::class);
        $tenant = $current->withoutTenant(static fn (): ?Tenant => Tenant::query()->find($tenantId));

        if ($tenant === null) {
            if (method_exists($job, 'fail')) {
                $job->fail(new TenantContextLost($tenantId));

                return null;
            }

            throw new TenantContextLost($tenantId);
        }

        return $current->runAs($tenant, static fn (): mixed => $next($job));
    }

    private function tenantIdFor(object $job): ?string
    {
        if (property_exists($job, 'tenantId') && is_string($job->tenantId) && $job->tenantId !== '') {
            return $job->tenantId;
        }

        $fromContext = Context::get('tenant_id');

        return is_string($fromContext) && $fromContext !== '' ? $fromContext : null;
    }
}
