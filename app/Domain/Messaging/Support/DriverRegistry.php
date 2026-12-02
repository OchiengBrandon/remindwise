<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Domain\Messaging\Contracts\SmsDriver;
use Illuminate\Container\Attributes\Tag;
use InvalidArgumentException;

/** All SMS drivers, tagged `remindwise.sms_drivers` (spec 06 §1). */
final readonly class DriverRegistry
{
    public const string TAG = 'remindwise.sms_drivers';

    /** @param iterable<SmsDriver> $drivers */
    public function __construct(#[Tag(self::TAG)] private iterable $drivers) {}

    public function get(string $key): SmsDriver
    {
        foreach ($this->drivers as $driver) {
            if ($driver->key() === $key) {
                return $driver;
            }
        }

        throw new InvalidArgumentException("Unknown SMS driver [{$key}].");
    }

    /** @return list<SmsDriver> */
    public function all(): array
    {
        return array_values(is_array($this->drivers) ? $this->drivers : iterator_to_array($this->drivers));
    }
}
