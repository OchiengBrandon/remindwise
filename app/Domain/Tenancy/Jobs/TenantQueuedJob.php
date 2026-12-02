<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Base class for every queued job that touches tenant data. The tenant id is captured from the
 * dispatching context automatically (Laravel Context) and restored before `handle()` runs.
 * Subclasses adding their own middleware must merge `parent::middleware()`.
 */
abstract class TenantQueuedJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @return list<object> */
    public function middleware(): array
    {
        return [new TenantAware];
    }
}
