<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationSyncRun;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<IntegrationSyncRun> */
class IntegrationSyncRunFactory extends Factory
{
    use ResolvesTenant;

    protected $model = IntegrationSyncRun::class;

    public function definition(): array
    {
        return ['tenant_id' => $this->currentTenantOrNew(), 'connection_id' => IntegrationConnection::factory(), 'job_key' => 'events', 'started_at' => now(), 'finished_at' => now(), 'status' => 'succeeded', 'stats' => ['updated' => 1]];
    }
}
