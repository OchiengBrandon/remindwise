<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Settings\Enums\SettingType;
use App\Domain\Settings\Models\SettingDefinition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SettingDefinition>
 */
class SettingDefinitionFactory extends Factory
{
    protected $model = SettingDefinition::class;

    public function definition(): array
    {
        $group = fake()->randomElement(['general', 'messaging', 'sms', 'scheduling', 'records']);
        $key = $group.'.'.fake()->unique()->lexify('setting_????????');

        return [
            'key' => $key,
            'group' => $group,
            'section' => null,
            'label' => ['en' => ucfirst(str_replace('_', ' ', substr($key, strpos($key, '.') + 1))), 'sw' => 'Mpangilio'],
            'description' => ['en' => 'Used by tests and local data.'],
            'type' => SettingType::String,
            'options' => null,
            'default_value' => 'default',
            'scopes_allowed' => ['platform', 'tenant', 'branch', 'user'],
            'is_secret' => false,
            'is_public' => false,
            'requires_permission' => 'settings.manage',
            'requires_feature' => null,
            'validation' => null,
            'ui_hint' => null,
            'sort_order' => fake()->numberBetween(0, 100),
            'is_active' => true,
        ];
    }

    /** @param array<string, mixed>|null $options */
    public function ofType(SettingType $type, mixed $default = null, ?array $options = null): static
    {
        return $this->state(fn (): array => ['type' => $type, 'default_value' => $default, 'options' => $options]);
    }

    /** @param list<string> $scopes */
    public function scopes(array $scopes): static
    {
        return $this->state(fn (): array => ['scopes_allowed' => $scopes]);
    }

    public function secret(): static
    {
        return $this->state(fn (): array => ['type' => SettingType::Secret, 'is_secret' => true, 'default_value' => null]);
    }

    public function public(): static
    {
        return $this->state(fn (): array => ['is_public' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
