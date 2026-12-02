<?php

declare(strict_types=1);

namespace App\Domain\Ops\Support;

/** Outcome of one health check. `summary` is a translatable UI string; `meta` holds the numbers. */
final readonly class HealthResult
{
    /** @param array<string, mixed> $meta */
    public function __construct(
        public HealthStatus $status,
        public string $summary,
        public array $meta = [],
    ) {}

    /** @param array<string, mixed> $meta */
    public static function ok(string $summary, array $meta = []): self
    {
        return new self(HealthStatus::Ok, $summary, $meta);
    }

    /** @param array<string, mixed> $meta */
    public static function warning(string $summary, array $meta = []): self
    {
        return new self(HealthStatus::Warning, $summary, $meta);
    }

    /** @param array<string, mixed> $meta */
    public static function failing(string $summary, array $meta = []): self
    {
        return new self(HealthStatus::Failing, $summary, $meta);
    }
}
