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

    /**
     * An email provider row (spec 07): no sender ID, driver-specific config.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, string>  $credentials
     */
    public function email(string $driver = 'log', array $config = [], array $credentials = []): static
    {
        return $this->state(fn (): array => [
            'channel' => 'email',
            'driver_key' => $driver,
            'name' => ucfirst($driver),
            'default_sender_id' => null,
            'config' => $config,
            'credentials' => $credentials,
        ]);
    }
}
