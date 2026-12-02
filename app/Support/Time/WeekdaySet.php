<?php

declare(strict_types=1);

namespace App\Support\Time;

use Carbon\CarbonInterface;
use InvalidArgumentException;
use JsonSerializable;

/** A set of ISO weekdays (1 = Monday … 7 = Sunday). */
final readonly class WeekdaySet implements JsonSerializable
{
    /** @var list<int> */
    public array $days;

    /** @param iterable<mixed> $days */
    public function __construct(iterable $days)
    {
        $set = [];
        foreach ($days as $day) {
            if (! is_numeric($day) || (int) $day < 1 || (int) $day > 7) {
                throw new InvalidArgumentException('Weekdays are ISO numbers 1 (Monday) to 7 (Sunday).');
            }
            $set[(int) $day] = (int) $day;
        }
        ksort($set);
        $this->days = array_values($set);
    }

    public function includes(int|CarbonInterface $day): bool
    {
        return in_array($day instanceof CarbonInterface ? $day->dayOfWeekIso : $day, $this->days, true);
    }

    public function isEmpty(): bool
    {
        return $this->days === [];
    }

    /** @return list<int> */
    public function jsonSerialize(): array
    {
        return $this->days;
    }
}
