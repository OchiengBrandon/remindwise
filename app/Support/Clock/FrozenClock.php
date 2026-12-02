<?php

declare(strict_types=1);

namespace App\Support\Clock;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use DateInterval;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

/**
 * Deterministic clock for tests and the workflow simulator's virtual clock.
 * Also pins Carbon's test-now so framework timestamps agree with domain time.
 */
final class FrozenClock implements Clock
{
    private CarbonImmutable $instant;

    public function __construct(DateTimeInterface|string $at = 'now')
    {
        $this->set($at);
    }

    public function now(DateTimeZone|string|null $timezone = null): CarbonImmutable
    {
        return $this->instant->setTimezone($timezone ?? 'UTC');
    }

    public function today(DateTimeZone|string|null $timezone = null): CarbonImmutable
    {
        return $this->now($timezone)->startOfDay();
    }

    public function set(DateTimeInterface|string $at): self
    {
        $this->instant = ($at instanceof DateTimeInterface
            ? CarbonImmutable::instance($at)
            : CarbonImmutable::parse($at, 'UTC'))->utc();

        CarbonImmutable::setTestNow($this->instant);
        Date::setTestNow($this->instant);

        return $this;
    }

    public function advance(DateInterval|string $interval): self
    {
        $step = is_string($interval) ? CarbonInterval::make($interval) : $interval;

        if (! $step instanceof DateInterval) {
            throw new InvalidArgumentException("Invalid interval [{$interval}].");
        }

        return $this->set($this->instant->add($step));
    }
}
