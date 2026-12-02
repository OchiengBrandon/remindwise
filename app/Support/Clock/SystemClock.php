<?php

declare(strict_types=1);

namespace App\Support\Clock;

use Carbon\CarbonImmutable;
use DateTimeZone;

final class SystemClock implements Clock
{
    public function now(DateTimeZone|string|null $timezone = null): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->setTimezone($timezone ?? 'UTC');
    }

    public function today(DateTimeZone|string|null $timezone = null): CarbonImmutable
    {
        return $this->now($timezone)->startOfDay();
    }
}
