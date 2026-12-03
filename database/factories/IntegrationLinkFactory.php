<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationLink;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<IntegrationLink> */
class IntegrationLinkFactory extends Factory
{
    use ResolvesTenant;

    protected $model = IntegrationLink::class;

    public function definition(): array
    {
        return ['tenant_id' => $this->currentTenantOrNew(), 'connection_id' => IntegrationConnection::factory(), 'local_type' => 'appointment', 'local_id' => (string) Str::ulid(), 'remote_id' => Str::random(26), 'synced_at' => now()];
    }
}
