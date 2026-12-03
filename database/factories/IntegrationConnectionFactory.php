<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Integrations\Models\IntegrationConnection;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<IntegrationConnection> */
class IntegrationConnectionFactory extends Factory
{
    use ResolvesTenant;

    protected $model = IntegrationConnection::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'definition_key' => 'http',
            'name' => 'Clinic system',
            'status' => IntegrationConnection::CONNECTED,
            'credentials' => ['token' => Str::random(20)],
            'config' => ['base_url' => 'https://emr.example.test/api', 'auth' => 'bearer'],
            'webhook_secret' => Str::random(40),
        ];
    }
}
