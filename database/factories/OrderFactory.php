<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Orders\Models\Order;
use App\Domain\Records\Models\Person;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    use ResolvesTenant;

    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'person_id' => Person::factory(),
            'number' => 'SO-'.fake()->unique()->numerify('#####'),
            'stage' => 'ordered',
            'attributes' => ['frame_brand' => fake()->randomElement(['Ray-Ban', 'Oakley', 'Silhouette']), 'lens_type' => 'Single vision'],
            'total_minor' => 1500000,
            'paid_minor' => 500000,
            'currency' => 'KES',
        ];
    }
}
