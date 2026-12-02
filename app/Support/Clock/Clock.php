<?php

declare(strict_types=1);

namespace App\Support\Clock;

use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * The single source of "now" for domain code (CLAUDE.md §4). Stored times are UTC;
 * business rules compute in the tenant/branch timezone through `now($tz)`.
 */
interface Clock
{
    public function now(DateTimeZone|string|null $timezone = null): CarbonImmutable;

    public function today(DateTimeZone|string|null $timezone = null): CarbonImmutable;
}
