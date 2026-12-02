<?php

declare(strict_types=1);

namespace App\Domain\Ops\Checks;

use App\Domain\Ops\Contracts\HealthCheck;
use App\Domain\Ops\Contracts\OpsSettings;
use App\Domain\Ops\Support\FailedJobs;
use App\Domain\Ops\Support\HealthResult;

final readonly class FailedJobsCheck implements HealthCheck
{
    public function __construct(private FailedJobs $failed, private OpsSettings $settings) {}

    public function key(): string
    {
        return 'failed_jobs';
    }

    public function label(): string
    {
        return __('Failed jobs');
    }

    public function run(): HealthResult
    {
        $hours = $this->settings->failedJobsWindowHours();
        $recent = $this->failed->countSince($hours);
        $meta = ['recent' => $recent, 'total' => $this->failed->count(), 'window_hours' => $hours];
        $summary = __(':count failed in the last :hours hours.', ['count' => $recent, 'hours' => $hours]);

        return match (true) {
            $recent >= $this->settings->failedJobsFailing() => HealthResult::failing($summary, $meta),
            $recent >= $this->settings->failedJobsWarning() => HealthResult::warning($summary, $meta),
            default => HealthResult::ok($summary, $meta),
        };
    }
}
