<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Models\SettingValue;
use App\Domain\Settings\Support\Scope;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SettingValue>
 */
class SettingValueFactory extends Factory
{
    protected $model = SettingValue::class;

    public function definition(): array
    {
        return [
            'definition_key' => SettingDefinition::factory(),
            'scope_type' => 'platform',
            'scope_id' => '',
            'value' => fake()->word(),
            'updated_by' => null,
        ];
    }

    public function at(Scope $scope): static
    {
        return $this->state(fn (): array => ['scope_type' => $scope->type, 'scope_id' => $scope->storageId()]);
    }

    public function forDefinition(SettingDefinition $definition): static
    {
        return $this->state(fn (): array => ['definition_key' => $definition->key]);
    }
}
