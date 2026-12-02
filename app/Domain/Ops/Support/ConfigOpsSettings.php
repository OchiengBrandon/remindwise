<?php

declare(strict_types=1);

namespace App\Domain\Ops\Support;

use App\Domain\Ops\Contracts\OpsSettings;

final class ConfigOpsSettings implements OpsSettings
{
    public function heartbeatStaleMinutes(): int
    {
        return config()->integer('remindwise.ops.heartbeat_stale_minutes');
    }

    public function queueLagWarningSeconds(): int
    {
        return config()->integer('remindwise.ops.queue_lag_warning_seconds');
    }

    public function queueLagFailingSeconds(): int
    {
        return config()->integer('remindwise.ops.queue_lag_failing_seconds');
    }

    public function failedJobsWindowHours(): int
    {
        return config()->integer('remindwise.ops.failed_jobs_window_hours');
    }

    public function failedJobsWarning(): int
    {
        return config()->integer('remindwise.ops.failed_jobs_warning');
    }

    public function failedJobsFailing(): int
    {
        return config()->integer('remindwise.ops.failed_jobs_failing');
    }

    public function failedJobsRetentionHours(): int
    {
        return config()->integer('remindwise.ops.failed_jobs_retention_hours');
    }

    public function batchesRetentionHours(): int
    {
        return config()->integer('remindwise.ops.batches_retention_hours');
    }

    public function diskFreeWarningPercent(): int
    {
        return config()->integer('remindwise.ops.disk_free_warning_percent');
    }

    public function sharedWorkerMaxTime(): int
    {
        return config()->integer('remindwise.ops.shared_worker_max_time');
    }

    public function sharedWorkerTries(): int
    {
        return config()->integer('remindwise.ops.shared_worker_tries');
    }

    public function healthToken(): ?string
    {
        // An explicit null health token still falls back to the deploy hook token.
        foreach (['remindwise.ops.health_token', 'remindwise.deploy_hook_token'] as $key) {
            $token = config($key);
            if (is_string($token) && $token !== '') {
                return $token;
            }
        }

        return null;
    }
}
