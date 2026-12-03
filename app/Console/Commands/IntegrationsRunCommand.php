<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Integrations\Contracts\OAuthConnector;
use App\Domain\Integrations\Exceptions\IntegrationException;
use App\Domain\Integrations\Jobs\RunIntegrationSync;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationSyncRun;
use App\Domain\Integrations\Support\ConnectorRegistry;
use App\Domain\Integrations\Support\OAuthFlow;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Clock\Clock;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Every minute: refresh OAuth tokens before they expire and start sync jobs that are due. */
#[Signature('remindwise:integrations-run')]
#[Description('Refresh integration sign-ins and run due sync jobs')]
final class IntegrationsRunCommand extends Command
{
    public function handle(ConnectorRegistry $registry, OAuthFlow $oauth, CurrentTenant $current, Clock $clock): int
    {
        $connections = IntegrationConnection::acrossTenants()->whereIn('status', [IntegrationConnection::CONNECTED, IntegrationConnection::ERROR])->get();
        $started = 0;
        foreach ($connections->groupBy('tenant_id') as $tenantId => $rows) {
            $tenant = Tenant::query()->whereKey($tenantId)->first();
            if ($tenant === null) {
                continue;
            }
            $current->runAs($tenant, function () use ($rows, $registry, $oauth, $clock, &$started): void {
                foreach ($rows as $connection) {
                    if (! $registry->has($connection->definition_key)) {
                        continue;
                    }
                    $connector = $registry->get($connection->definition_key);
                    if ($connector instanceof OAuthConnector && $oauth->needsRefresh($connection)) {
                        try {
                            $oauth->refresh($connection);
                        } catch (IntegrationException $e) {
                            $this->components->warn($connection->name.': '.$e->getMessage());

                            continue;
                        }
                    }
                    foreach ($connector->definition()->syncJobs as $job => $spec) {
                        if (! (bool) (($connection->config['sync_jobs'] ?? [])[$job] ?? true)) {
                            continue;
                        }
                        $last = IntegrationSyncRun::query()->where('connection_id', $connection->id)->where('job_key', $job)->latest('started_at')->value('started_at');
                        if ($last === null || $clock->now()->diffInMinutes($last, true) >= $spec['every_minutes']) {
                            dispatch(new RunIntegrationSync($connection->id, $job));
                            $started++;
                        }
                    }
                }
            });
        }
        $this->components->info("Started {$started} sync job(s).");

        return self::SUCCESS;
    }
}
