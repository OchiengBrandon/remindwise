<?php

declare(strict_types=1);

namespace App\Domain\Email\Support;

use App\Domain\Email\Contracts\EmailDriver;
use Illuminate\Container\Attributes\Tag;
use InvalidArgumentException;

/** All email drivers, tagged `remindwise.email_drivers` (spec 07 §1). */
final readonly class EmailDriverRegistry
{
    public const string TAG = 'remindwise.email_drivers';

    /** @param iterable<EmailDriver> $drivers */
    public function __construct(#[Tag(self::TAG)] private iterable $drivers) {}

    public function get(string $key): EmailDriver
    {
        foreach ($this->drivers as $driver) {
            if ($driver->key() === $key) {
                return $driver;
            }
        }

        throw new InvalidArgumentException("Unknown email driver [{$key}].");
    }

    /** @return list<EmailDriver> */
    public function all(): array
    {
        return array_values(is_array($this->drivers) ? $this->drivers : iterator_to_array($this->drivers));
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_map(static fn (EmailDriver $d): string => $d->key(), $this->all());
    }
}
