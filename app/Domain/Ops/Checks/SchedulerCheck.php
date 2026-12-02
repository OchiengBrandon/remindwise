<?php

declare(strict_types=1);

namespace App\Domain\Ops\Checks;

use App\Domain\Ops\Contracts\HealthCheck;
use App\Domain\Ops\Contracts\OpsSettings;
use App\Domain\Ops\Models\SystemHeartbeat;
use App\Domain\Ops\Support\HealthResult;
use App\Support\Clock\Clock;

/** Alerts when the cron-driven scheduler stops writing its heartbeat (spec 20 §2, spec 24 §6). */
final readonly class SchedulerCheck implements HealthCheck
{
    public function __construct(private OpsSettings $settings, private Clock $clock) {}

    public function key(): string
    {
        return 'scheduler';
    }

    public function label(): string
    {
        return __('Scheduler');
    }

    public function run(): HealthResult
    {
        $beat = SystemHeartbeat::query()->find(SystemHeartbeat::SCHEDULER);

        if ($beat === null) {
            return HealthResult::failing(__('The scheduler has never run. Add the cron entry from the runbook.'), ['last_beat_at' => null]);
        }

        $age = (int) $beat->beat_at->diffInSeconds($this->clock->now(), true);
        $meta = ['last_beat_at' => $beat->beat_at->toIso8601String(), 'age_seconds' => $age, ...($beat->meta ?? [])];

        return $age > $this->settings->heartbeatStaleMinutes() * 60
            ? HealthResult::failing(__('No heartbeat for :minutes minutes. Check the cron entry.', ['minutes' => intdiv($age, 60)]), $meta)
            : HealthResult::ok(__('Last heartbeat :seconds seconds ago.', ['seconds' => $age]), $meta);
    }
}
