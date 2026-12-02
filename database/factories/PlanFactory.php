<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Platform\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    public function definition(): array
    {
        $tier = fake()->unique()->randomElement(['starter', 'growth', 'clinic', 'pro', 'enterprise']).'-'.fake()->unique()->numberBetween(1, 9999);

        return [
            'key' => $tier,
            'name' => ['en' => ucfirst(strtok($tier, '-') ?: $tier), 'sw' => ucfirst(strtok($tier, '-') ?: $tier)],
            'description' => ['en' => 'For growing businesses'],
            'limits' => [
                'users' => 10, 'branches' => 3, 'patients' => 5000, 'monthly_sms_included' => 1000,
                'email_included' => 5000, 'workflows' => 20, 'api_access' => true, 'integrations' => ['mpesa'],
            ],
            'price_minor' => 450000,
            'currency' => 'KES',
            'billing_period' => 'monthly',
            'is_public' => true,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
