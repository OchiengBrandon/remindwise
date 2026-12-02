<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Identity\Enums\MembershipStatus;
use App\Domain\Identity\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Membership>
 */
class MembershipFactory extends Factory
{
    protected $model = Membership::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'user_id' => User::factory(),
            'is_owner' => false,
            'title' => fake()->randomElement([null, 'Front desk', 'Clinic manager', 'Technician']),
            'branch_ids' => null,
            'status' => MembershipStatus::Active,
            'joined_at' => now(),
        ];
    }

    public function owner(): static
    {
        return $this->state(fn (): array => ['is_owner' => true]);
    }

    public function invited(): static
    {
        return $this->state(fn (): array => ['status' => MembershipStatus::Invited, 'invited_at' => now(), 'joined_at' => null]);
    }

    public function disabled(): static
    {
        return $this->state(fn (): array => ['status' => MembershipStatus::Disabled]);
    }

    /** @param list<string> $branchIds */
    public function restrictedTo(array $branchIds): static
    {
        return $this->state(fn (): array => ['branch_ids' => $branchIds]);
    }
}
