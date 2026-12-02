<?php

declare(strict_types=1);

use App\Support\Time\LocalTime;
use App\Support\Time\TimeRange;
use App\Support\Time\WeekdaySet;
use Carbon\CarbonImmutable;

it('parses and formats local times', function (): void {
    expect(LocalTime::parse('07:05')->minutesOfDay())->toBe(425)
        ->and(LocalTime::parse('07:05:59')->format())->toBe('07:05')
        ->and(LocalTime::parse('18:30')->on(CarbonImmutable::parse('2026-12-02', 'Africa/Nairobi'))->toIso8601String())->toBe('2026-12-02T18:30:00+03:00')
        ->and(fn (): LocalTime => LocalTime::parse('7:5'))->toThrow(InvalidArgumentException::class)
        ->and(fn (): LocalTime => new LocalTime(24, 0))->toThrow(InvalidArgumentException::class);
});

it('checks membership of day windows, including ones that wrap midnight', function (): void {
    $day = TimeRange::from(['start' => '08:00', 'end' => '17:00']);
    $night = TimeRange::from(['start' => '21:00', 'end' => '07:00']);

    expect($day->contains(LocalTime::parse('08:00')))->toBeTrue()
        ->and($day->contains(LocalTime::parse('17:00')))->toBeFalse()
        ->and($night->contains(LocalTime::parse('03:00')))->toBeTrue()
        ->and($night->contains(LocalTime::parse('12:00')))->toBeFalse()
        ->and($night->jsonSerialize())->toBe(['start' => '21:00', 'end' => '07:00'])
        ->and(fn (): TimeRange => TimeRange::from(['start' => '08:00']))->toThrow(InvalidArgumentException::class);
});

it('keeps weekday sets sorted and unique', function (): void {
    $set = new WeekdaySet([7, 1, '3', 1]);

    expect($set->days)->toBe([1, 3, 7])
        ->and($set->includes(CarbonImmutable::parse('2026-12-06')))->toBeTrue() // Sunday
        ->and($set->includes(2))->toBeFalse()
        ->and((new WeekdaySet([]))->isEmpty())->toBeTrue()
        ->and(fn (): WeekdaySet => new WeekdaySet([0]))->toThrow(InvalidArgumentException::class);
});
