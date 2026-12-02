<?php

declare(strict_types=1);

namespace App\Support\Facades;

use App\Support\Clock\Clock as ClockContract;
use App\Support\Clock\FrozenClock;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Facades\Facade;

/**
 * @method static CarbonImmutable now(DateTimeZone|string|null $timezone = null)
 * @method static CarbonImmutable today(DateTimeZone|string|null $timezone = null)
 *
 * @see ClockContract
 */
final class Clock extends Facade
{
    /** Freeze time (tests, simulator). Returns the frozen clock so callers can advance it. */
    public static function fake(DateTimeInterface|string $at = 'now'): FrozenClock
    {
        $clock = new FrozenClock($at);
        self::swap($clock);

        return $clock;
    }

    protected static function getFacadeAccessor(): string
    {
        return ClockContract::class;
    }
}
