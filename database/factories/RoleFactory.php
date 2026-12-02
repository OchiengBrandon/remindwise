<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Identity\Models\Role;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    use ResolvesTenant;

    protected $model = Role::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'name' => fake()->unique()->randomElement(['Receptionist', 'Clinic Admin', 'Technician', 'Viewer', 'Manager', 'Cashier']).' '.fake()->unique()->numberBetween(1, 99999),
            'guard_name' => 'web',
            'description' => fake()->sentence(),
            'is_locked' => false,
        ];
    }

    public function locked(): static
    {
        return $this->state(fn (): array => ['is_locked' => true]);
    }
}
