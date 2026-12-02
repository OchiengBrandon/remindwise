<?php

declare(strict_types=1);

namespace App\Support\Time;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/** A wall-clock time of day (HH:MM) without date or zone; applied in a tenant/branch timezone. */
final readonly class LocalTime implements JsonSerializable, Stringable
{
    public function __construct(public int $hour, public int $minute)
    {
        if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
            throw new InvalidArgumentException("Invalid time {$hour}:{$minute}.");
        }
    }

    public static function parse(string $value): self
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', trim($value), $m) !== 1) {
            throw new InvalidArgumentException("Invalid time [{$value}], expected HH:MM.");
        }

        return new self((int) $m[1], (int) $m[2]);
    }

    public function minutesOfDay(): int
    {
        return $this->hour * 60 + $this->minute;
    }

    /** This time on the given date, in the date's timezone. */
    public function on(CarbonImmutable $date): CarbonImmutable
    {
        return $date->setTime($this->hour, $this->minute);
    }

    public function format(): string
    {
        return sprintf('%02d:%02d', $this->hour, $this->minute);
    }

    public function __toString(): string
    {
        return $this->format();
    }

    public function jsonSerialize(): string
    {
        return $this->format();
    }
}
