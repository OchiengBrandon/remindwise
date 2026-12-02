<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Support;

use App\Domain\Tenancy\Contracts\TenancyResolutionSettings;
use App\Domain\Tenancy\Models\TenantDomain;

/** Maps an HTTP host to a tenant slug: verified custom domain first, then `{slug}.{root_domain}`. */
final readonly class TenantHostResolver
{
    public function __construct(private TenancyResolutionSettings $settings) {}

    public function slugForHost(string $host): ?string
    {
        $host = strtolower(rtrim($host, '.'));

        $domain = TenantDomain::query()
            ->where('domain', $host)
            ->whereNotNull('verified_at')
            ->with('tenant:id,slug')
            ->first();

        if ($domain?->tenant !== null) {
            return $domain->tenant->slug;
        }

        $root = $this->settings->rootDomain();

        if ($this->settings->mode() !== TenancyResolutionSettings::MODE_SUBDOMAIN || $root === null) {
            return null;
        }

        $suffix = '.'.$root;

        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $label = substr($host, 0, -strlen($suffix));

        if ($label === '' || str_contains($label, '.') || in_array($label, $this->reserved(), true)) {
            return null;
        }

        return $label;
    }

    /** @return list<string> */
    private function reserved(): array
    {
        $reserved = config('remindwise.tenancy.reserved_slugs');

        return is_array($reserved) ? array_values(array_filter($reserved, is_string(...))) : [];
    }
}
