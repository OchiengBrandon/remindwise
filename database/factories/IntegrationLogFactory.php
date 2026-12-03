<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationLog;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<IntegrationLog> */
class IntegrationLogFactory extends Factory
{
    use ResolvesTenant;

    protected $model = IntegrationLog::class;

    public function definition(): array
    {
        return ['tenant_id' => $this->currentTenantOrNew(), 'connection_id' => IntegrationConnection::factory(), 'direction' => 'out', 'method' => 'GET', 'url' => 'https://emr.example.test/api/ping', 'status_code' => 200, 'duration_ms' => 120, 'created_at' => now()];
    }
}
