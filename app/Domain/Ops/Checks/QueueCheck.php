<?php

declare(strict_types=1);

namespace App\Domain\Ops\Checks;

use App\Domain\Ops\Contracts\HealthCheck;
use App\Domain\Ops\Contracts\OpsSettings;
use App\Domain\Ops\Support\HealthResult;
use App\Domain\Ops\Support\HealthStatus;
use App\Support\Clock\Clock;
use Illuminate\Contracts\Queue\Factory as QueueFactory;

/** Pending size and oldest-job age per named queue (spec 20 §3), graded by the lag thresholds. */
final readonly class QueueCheck implements HealthCheck
{
    public function __construct(
        private QueueFactory $queues,
        private OpsSettings $settings,
        private Clock $clock,
    ) {}

    public function key(): string
    {
        return 'queues';
    }

    public function label(): string
    {
        return __('Queues');
    }

    public function run(): HealthResult
    {
        $connection = $this->queues->connection();
        $now = $this->clock->now()->getTimestamp();
        $rows = [];
        $statuses = [];

        foreach (config()->array('remindwise.queues') as $name) {
            $name = (string) $name;
            $size = $connection->size($name);
            $oldest = method_exists($connection, 'creationTimeOfOldestPendingJob') ? $connection->creationTimeOfOldestPendingJob($name) : null;
            $lag = is_numeric($oldest) ? max(0, $now - (int) $oldest) : 0;

            $status = match (true) {
                $lag >= $this->settings->queueLagFailingSeconds() => HealthStatus::Failing,
                $lag >= $this->settings->queueLagWarningSeconds() => HealthStatus::Warning,
                default => HealthStatus::Ok,
            };
            $statuses[] = $status;
            $rows[] = ['queue' => $name, 'size' => $size, 'lag_seconds' => $lag, 'status' => $status->value];
        }

        $worst = HealthStatus::worst($statuses);
        $total = array_sum(array_column($rows, 'size'));
        $maxLag = $rows === [] ? 0 : max(array_column($rows, 'lag_seconds'));
        $meta = ['connection' => $connection->getConnectionName(), 'queues' => $rows];

        return match ($worst) {
            HealthStatus::Ok => HealthResult::ok(__(':count jobs waiting.', ['count' => $total]), $meta),
            default => new HealthResult($worst, __('Oldest job has waited :seconds seconds.', ['seconds' => $maxLag]), $meta),
        };
    }
}
