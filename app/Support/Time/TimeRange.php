<?php

declare(strict_types=1);

namespace App\Support\Time;

use InvalidArgumentException;
use JsonSerializable;

/** A daily window such as quiet hours; may wrap past midnight (21:00 → 07:00). */
final readonly class TimeRange implements JsonSerializable
{
    public function __construct(public LocalTime $start, public LocalTime $end) {}

    /** @param array{start?: mixed, end?: mixed}|mixed $value */
    public static function from(mixed $value): self
    {
        if (! is_array($value) || ! is_string($value['start'] ?? null) || ! is_string($value['end'] ?? null)) {
            throw new InvalidArgumentException('A time range needs "start" and "end" as HH:MM.');
        }

        return new self(LocalTime::parse($value['start']), LocalTime::parse($value['end']));
    }

    public function wrapsMidnight(): bool
    {
        return $this->end->minutesOfDay() <= $this->start->minutesOfDay();
    }

    /** Whether a time of day falls inside the window (start inclusive, end exclusive). */
    public function contains(LocalTime $time): bool
    {
        $t = $time->minutesOfDay();
        $s = $this->start->minutesOfDay();
        $e = $this->end->minutesOfDay();

        return $this->wrapsMidnight() ? ($t >= $s || $t < $e) : ($t >= $s && $t < $e);
    }

    /** @return array{start: string, end: string} */
    public function jsonSerialize(): array
    {
        return ['start' => $this->start->format(), 'end' => $this->end->format()];
    }
}
