<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Support;

use App\Domain\Tenancy\Exceptions\NoTenantContext;
use App\Domain\Tenancy\Models\Tenant;
use Closure;

/**
 * Request/job-scoped tenant context (singleton). Never uses global timezone or static state
 * beyond the container instance, so queue workers can switch tenants between jobs.
 */
final class CurrentTenant
{
    private ?Tenant $tenant = null;

    /** @var list<Closure(?Tenant): void> */
    private array $listeners = [];

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;

        foreach ($this->listeners as $listener) {
            $listener($tenant);
        }
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    /** @throws NoTenantContext */
    public function require(): Tenant
    {
        return $this->tenant ?? throw new NoTenantContext;
    }

    public function id(): ?string
    {
        return $this->tenant?->getKey();
    }

    public function check(): bool
    {
        return $this->tenant instanceof Tenant;
    }

    public function forget(): void
    {
        $this->set(null);
    }

    public function timezone(): string
    {
        return $this->require()->timezone;
    }

    /**
     * Run a callback inside another tenant's context, restoring the previous one afterwards.
     *
     * @template TReturn
     *
     * @param  Closure(Tenant): TReturn  $callback
     * @return TReturn
     */
    public function runAs(Tenant $tenant, Closure $callback): mixed
    {
        $previous = $this->tenant;
        $this->set($tenant);

        try {
            return $callback($tenant);
        } finally {
            $this->set($previous);
        }
    }

    /**
     * Run a callback with no tenant context (platform operations across tenants).
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function withoutTenant(Closure $callback): mixed
    {
        $previous = $this->tenant;
        $this->set(null);

        try {
            return $callback();
        } finally {
            $this->set($previous);
        }
    }

    /** Hooks other modules use to follow tenant switches (permissions team id, log context…). */
    public function onChange(Closure $listener): void
    {
        $this->listeners[] = $listener;
    }
}
