<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Ops\Checks\CacheCheck;
use App\Domain\Ops\Checks\DatabaseCheck;
use App\Domain\Ops\Checks\FailedJobsCheck;
use App\Domain\Ops\Checks\QueueCheck;
use App\Domain\Ops\Checks\SchedulerCheck;
use App\Domain\Ops\Checks\StorageCheck;
use App\Domain\Ops\Contracts\OpsSettings;
use App\Domain\Ops\Support\ConfigOpsSettings;
use App\Domain\Ops\Support\HealthReport;
use Illuminate\Support\ServiceProvider;

class OpsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singletonIf(OpsSettings::class, ConfigOpsSettings::class);

        // Later modules tag their own checks (outbox lag, wake-up lag, provider status).
        $this->app->tag([
            DatabaseCheck::class,
            CacheCheck::class,
            SchedulerCheck::class,
            QueueCheck::class,
            FailedJobsCheck::class,
            StorageCheck::class,
        ], HealthReport::TAG);
    }
}
