<?php

declare(strict_types=1);

namespace App\Domain\Ops\Contracts;

use App\Domain\Ops\Support\HealthResult;

/**
 * One System Health probe. Modules register more (outbox lag, wake-up lag, provider status) by
 * tagging their implementation with HealthCheckRegistry::TAG.
 */
interface HealthCheck
{
    /** Stable machine key, e.g. `database`. */
    public function key(): string;

    /** UI label (translated through lang/*.json). */
    public function label(): string;

    public function run(): HealthResult;
}
