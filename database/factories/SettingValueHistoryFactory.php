<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Settings\Models\SettingValueHistory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SettingValueHistory>
 */
class SettingValueHistoryFactory extends Factory
{
    protected $model = SettingValueHistory::class;

    public function definition(): array
    {
        return [
            'definition_key' => 'general.business_name',
            'scope_type' => 'platform',
            'scope_id' => '',
            'old_value' => null,
            'new_value' => fake()->company(),
            'changed_by_type' => null,
            'changed_by' => null,
            'changed_at' => now(),
            'reason' => null,
        ];
    }
}
