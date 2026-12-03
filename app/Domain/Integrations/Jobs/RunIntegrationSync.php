<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Jobs;

use App\Domain\Integrations\Exceptions\IntegrationException;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationSyncRun;
use App\Domain\Integrations\Support\ConnectionHealth;
use App\Domain\Integrations\Support\ConnectorRegistry;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Clock\Clock;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/** One sync job run for one connection, continuing from the last successful run's cursor. */
final class RunIntegrationSync implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $uniqueFor = 600;

    public function __construct(public string $connectionId, public string $jobKey) {}

    public function uniqueId(): string
    {
        return $this->connectionId.':'.$this->jobKey;
    }

    public function handle(CurrentTenant $current, ConnectorRegistry $registry, ConnectionHealth $health, Clock $clock): void
    {
        $connection = IntegrationConnection::acrossTenants()->whereKey($this->connectionId)->first();
        if ($connection === null || ! $connection->isLive() || ! $registry->has($connection->definition_key)) {
            return;
        }
        $tenant = Tenant::query()->whereKey($connection->tenant_id)->firstOrFail();

        $current->runAs($tenant, function () use ($connection, $registry, $health, $clock): void {
            $cursor = IntegrationSyncRun::query()->where('connection_id', $connection->id)->where('job_key', $this->jobKey)
                ->where('status', 'succeeded')->latest('started_at')->value('cursor');
            $run = IntegrationSyncRun::query()->create([
                'connection_id' => $connection->id,
                'job_key' => $this->jobKey,
                'started_at' => $clock->now(),
                'status' => 'running',
            ]);
            try {
                $result = $registry->get($connection->definition_key)->sync($this->jobKey, $connection, is_array($cursor) ? $cursor : null);
                $run->forceFill(['status' => 'succeeded', 'finished_at' => $clock->now(), 'stats' => $result->stats, 'cursor' => $result->cursor])->save();
            } catch (IntegrationException $e) {
                $run->forceFill(['status' => 'failed', 'finished_at' => $clock->now(), 'error' => $e->getMessage(), 'cursor' => $cursor])->save();
                $health->failed($connection, $e->getMessage());
            } catch (Throwable $e) {
                $run->forceFill(['status' => 'failed', 'finished_at' => $clock->now(), 'error' => __('Unexpected error. Details are in the server log.'), 'cursor' => $cursor])->save();
                report($e);
            }
        });
    }
}
