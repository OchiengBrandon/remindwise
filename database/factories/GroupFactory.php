<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Records\Models\Group;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Group>
 */
class GroupFactory extends Factory
{
    use ResolvesTenant;

    protected $model = Group::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'name' => fake()->unique()->words(2, true),
            'description' => fake()->sentence(),
            'type' => Group::STATIC,
            'entity_scope' => Group::MEMBER_PERSON,
            'rule' => null,
            'color' => fake()->hexColor(),
            'is_archived' => false,
        ];
    }

    public function dynamic(string $rule = 'recall_due_30d'): static
    {
        return $this->state(['type' => Group::DYNAMIC, 'rule' => $rule]);
    }

    public function archived(): static
    {
        return $this->state(['is_archived' => true]);
    }
}
