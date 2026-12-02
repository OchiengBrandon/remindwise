<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Contracts;

/**
 * Platform settings that drive tenant resolution (spec 01 §4): `tenancy.resolution_mode`
 * and `platform.root_domain`. Bound to the Settings service once module 02 exists.
 */
interface TenancyResolutionSettings
{
    public const string MODE_SUBDOMAIN = 'subdomain';

    public const string MODE_PATH = 'path';

    /** @return self::MODE_* */
    public function mode(): string;

    public function rootDomain(): ?string;
}
