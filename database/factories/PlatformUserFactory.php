<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Platform\Enums\PlatformRole;
use App\Domain\Platform\Models\PlatformUser;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<PlatformUser>
 */
class PlatformUserFactory extends Factory
{
    protected $model = PlatformUser::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => Hash::make('password'),
            'role' => PlatformRole::Owner,
            'status' => 'active',
        ];
    }

    public function role(PlatformRole $role): static
    {
        return $this->state(fn (): array => ['role' => $role]);
    }

    public function disabled(): static
    {
        return $this->state(fn (): array => ['status' => 'disabled']);
    }
}
