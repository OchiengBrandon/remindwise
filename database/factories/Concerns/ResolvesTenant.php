<?php

declare(strict_types=1);

namespace Database\Factories\Concerns;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use Closure;
use Database\Factories\TenantFactory;

/** Tenant-owned factories default to the active tenant, or a new tenant outside any context. */
trait ResolvesTenant
{
    /** @return Closure(): (string|TenantFactory) */
    protected function currentTenantOrNew(): Closure
    {
        return static fn (): string|TenantFactory => resolve(CurrentTenant::class)->id() ?? Tenant::factory();
    }
}
