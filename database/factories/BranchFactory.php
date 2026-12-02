<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Tenancy\Models\Branch;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    use ResolvesTenant;

    protected $model = Branch::class;

    public function definition(): array
    {
        $place = fake()->randomElement([
            ['Westlands', 'Nairobi', -1.2676, 36.8108],
            ['CBD', 'Nairobi', -1.2864, 36.8172],
            ['Eldoret Town', 'Uasin Gishu', 0.5143, 35.2698],
            ['Milimani', 'Kisumu', -0.0917, 34.7680],
            ['Nyali', 'Mombasa', -4.0435, 39.7036],
        ]);

        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'code' => Str::upper(Str::substr(Str::slug($place[0], ''), 0, 3)).fake()->unique()->numberBetween(10, 999),
            'name' => $place[0],
            'phone' => '+2547'.fake()->numerify('########'),
            'email' => fake()->safeEmail(),
            'address_line' => fake()->streetAddress(),
            'town' => $place[0],
            'county' => $place[1],
            'latitude' => $place[2],
            'longitude' => $place[3],
            'timezone' => null,
            'is_default' => false,
            'is_active' => true,
        ];
    }

    public function default(): static
    {
        return $this->state(fn (): array => ['is_default' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
