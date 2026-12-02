<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Scheduling\Models\AppointmentType;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AppointmentType>
 */
class AppointmentTypeFactory extends Factory
{
    use ResolvesTenant;

    protected $model = AppointmentType::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'key' => fake()->unique()->lexify('type_????'),
            'name' => ['en' => 'Eye examination', 'sw' => 'Uchunguzi wa macho'],
            'duration_minutes' => 30,
            'color' => '#0EA5E9',
            'prep_instructions' => ['en' => 'Bring your current glasses.'],
            'recall_interval' => 'P1Y',
            'is_active' => true,
        ];
    }
}
