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

    public function deployHookIps(): array
    {
        return array_values(array_map(strval(...), config()->array('remindwise.ops.deploy_hook_ips')));
    }

    public function phpCliBinary(): string
    {
        $configured = config('remindwise.ops.php_cli_binary');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        // Under PHP-FPM, PHP_BINARY is the FPM/CGI binary; the CLI sits next to it in PHP_BINDIR.
        return preg_match('/(fpm|cgi)/i', basename(PHP_BINARY)) === 1 ? PHP_BINDIR.'/php' : PHP_BINARY;
    }

    public function deployRoot(): ?string
    {
        $configured = config('remindwise.ops.deploy_root');
        if (is_string($configured) && $configured !== '') {
            return rtrim($configured, '/');
        }

        $base = realpath(base_path()) ?: base_path();

        return basename(dirname($base)) === 'releases' ? dirname($base, 2) : null;
    }

    public function deployTimeoutSeconds(): int
    {
        return config()->integer('remindwise.ops.deploy_timeout_seconds');
    }

    public function storageCacheSeconds(): int
    {
        return config()->integer('remindwise.ops.storage_cache_seconds');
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
