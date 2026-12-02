<?php

declare(strict_types=1);

namespace App\Domain\Ops\Support;

/** Engine state of a health check (not business data). */
enum HealthStatus: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Failing = 'failing';

    public function severity(): int
    {
        return match ($this) {
            self::Ok => 0,
            self::Warning => 1,
            self::Failing => 2,
        };
    }

    /** @param iterable<self> $statuses */
    public static function worst(iterable $statuses): self
    {
        $worst = self::Ok;
        foreach ($statuses as $status) {
            if ($status->severity() > $worst->severity()) {
                $worst = $status;
            }
        }

        return $worst;
    }
}
