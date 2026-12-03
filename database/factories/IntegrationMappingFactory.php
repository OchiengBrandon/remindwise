<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationMapping;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<IntegrationMapping> */
class IntegrationMappingFactory extends Factory
{
    use ResolvesTenant;

    protected $model = IntegrationMapping::class;

    public function definition(): array
    {
        return ['tenant_id' => $this->currentTenantOrNew(), 'connection_id' => IntegrationConnection::factory(), 'direction' => 'in', 'source_path' => '$.patient.phone', 'target' => 'person.phone_primary', 'is_key' => true];
    }
}
