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
use App\Domain\Platform\Enums\PlatformAbility;
use App\Domain\Platform\Models\PlatformUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Horizon;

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

    public function boot(): void
    {
        // Horizon (vps) is an operator tool: same access rule as System Health, in every environment.
        Horizon::auth(static function (Request $request): bool {
            $operator = Auth::guard('platform')->user();

            return $operator instanceof PlatformUser && $operator->isActive() && $operator->allows(PlatformAbility::ViewHealth);
        });
    }
}
