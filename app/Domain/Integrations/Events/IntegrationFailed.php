<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Events;

use App\Domain\Integrations\Models\IntegrationConnection;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** `integration.sync_failed` (spec 10): a connection turned `error` after repeated failures. */
final readonly class IntegrationFailed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public IntegrationConnection $connection, public string $error) {}
}
