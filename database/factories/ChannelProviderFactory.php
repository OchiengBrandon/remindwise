<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Messaging\Models\ChannelProvider;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ChannelProvider>
 */
class ChannelProviderFactory extends Factory
{
    use ResolvesTenant;

    protected $model = ChannelProvider::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'channel' => 'sms',
            'driver_key' => 'log',
            'name' => 'Log (development)',
            'credentials' => [],
            'config' => [],
            'default_sender_id' => 'CLINIC',
            'dlr_secret' => Str::random(40),
            'is_active' => true,
            'is_default' => true,
        ];
    }
}
