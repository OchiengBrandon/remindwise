<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Records\Models\Person;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Person>
 */
class PersonFactory extends Factory
{
    use ResolvesTenant;

    protected $model = Person::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'number' => 'P-'.fake()->unique()->numerify('######'),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'gender' => fake()->randomElement(['female', 'male']),
            'date_of_birth' => fake()->dateTimeBetween('-80 years', '-5 years')->format('Y-m-d'),
            'phone_primary' => '+2547'.fake()->numerify('########'),
            'email' => fake()->boolean(60) ? fake()->safeEmail() : null,
            'preferred_language' => fake()->randomElement(['en', 'sw']),
            'source' => 'walk_in',
            'status' => 'active',
        ];
    }
}
