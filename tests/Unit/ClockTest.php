<?php

declare(strict_types=1);

use App\Support\Clock\Clock as ClockContract;
use App\Support\Clock\SystemClock;
use App\Support\Facades\Clock;
use Carbon\CarbonImmutable;

it('resolves the system clock by default and returns UTC', function (): void {
    expect(resolve(ClockContract::class))->toBeInstanceOf(SystemClock::class)
        ->and(Clock::now()->getTimezone()->getName())->toBe('UTC');
});

it('freezes, advances and converts time zones', function (): void {
    $clock = Clock::fake('2026-12-02 21:30:00');

    expect(Clock::now()->toDateTimeString())->toBe('2026-12-02 21:30:00')
        ->and(Clock::now('Africa/Nairobi')->toDateTimeString())->toBe('2026-12-03 00:30:00')
        ->and(Clock::today('Africa/Nairobi')->toDateString())->toBe('2026-12-03')
        ->and(now()->toDateTimeString())->toBe('2026-12-02 21:30:00');

    $clock->advance('P1DT2H');

    expect(Clock::now()->toDateTimeString())->toBe('2026-12-03 23:30:00')
        ->and(CarbonImmutable::now()->toDateTimeString())->toBe('2026-12-03 23:30:00');
});
