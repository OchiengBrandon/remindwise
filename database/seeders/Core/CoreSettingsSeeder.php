<?php

declare(strict_types=1);

namespace Database\Seeders\Core;

use App\Domain\Settings\Enums\SettingType;
use App\Domain\Settings\Models\SettingDefinition;
use Illuminate\Database\Seeder;

/**
 * Core setting definitions (spec 02 §6) from `data/settings.php`. Adds missing definitions only:
 * the platform owner may have edited existing ones, and those edits are kept.
 */
final class CoreSettingsSeeder extends Seeder
{
    private const array SCOPES = ['P' => 'platform', 'T' => 'tenant', 'B' => 'branch', 'U' => 'user'];

    public function run(): void
    {
        /** @var array<string, array<string, array{0: string, 1: mixed, 2: string, 3: string, 4: string, 5: array<string, mixed>}>> $groups */
        $groups = require __DIR__.'/data/settings.php';

        foreach ($groups as $group => $definitions) {
            $order = 0;
            foreach ($definitions as $key => [$type, $default, $scopes, $en, $sw, $extra]) {
                $order += 10;
                SettingDefinition::query()->firstOrCreate(['key' => $key], [
                    'group' => $group,
                    'section' => $extra['section'] ?? null,
                    'label' => ['en' => $en, 'sw' => $sw],
                    'description' => $extra['description'] ?? null,
                    'type' => SettingType::from($type),
                    'options' => $extra['options'] ?? null,
                    'default_value' => $default,
                    'scopes_allowed' => array_values(array_map(static fn (string $c): string => self::SCOPES[$c], str_split($scopes))),
                    'is_secret' => $type === SettingType::Secret->value,
                    'is_public' => $extra['is_public'] ?? false,
                    'requires_permission' => 'settings.manage',
                    'requires_feature' => $extra['requires_feature'] ?? null,
                    'ui_hint' => $extra['ui_hint'] ?? null,
                    'sort_order' => $order,
                    'is_active' => true,
                ]);
            }
        }
    }
}
