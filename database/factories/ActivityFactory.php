<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Audit\Models\Activity;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    use ResolvesTenant;

    protected $model = Activity::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'log_name' => 'audit',
            'description' => 'updated',
            'event' => 'updated',
            'properties' => ['old' => ['name' => 'Westlands'], 'attributes' => ['name' => 'Westlands Clinic']],
        ];
    }
}
