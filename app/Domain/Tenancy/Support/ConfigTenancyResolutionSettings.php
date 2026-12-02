<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Support;

use App\Domain\Tenancy\Contracts\TenancyResolutionSettings;

/** Fallback used before the Settings service is available (install, tests). */
final class ConfigTenancyResolutionSettings implements TenancyResolutionSettings
{
    public function mode(): string
    {
        return config('remindwise.tenancy.resolution_mode') === self::MODE_SUBDOMAIN ? self::MODE_SUBDOMAIN : self::MODE_PATH;
    }

    public function rootDomain(): ?string
    {
        $domain = config('remindwise.tenancy.root_domain');

        return is_string($domain) && $domain !== '' ? strtolower($domain) : null;
    }
}
