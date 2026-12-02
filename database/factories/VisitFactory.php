<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Models\Visit;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Visit>
 */
class VisitFactory extends Factory
{
    use ResolvesTenant;

    protected $model = Visit::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'person_id' => Person::factory(),
            'visited_at' => now()->subDays(fake()->numberBetween(1, 400)),
            'recall_interval' => 'P1Y',
        ];
    }
}
