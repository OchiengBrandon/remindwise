<?php

declare(strict_types=1);

use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Support\SettingValidator;
use App\Support\Facades\Settings;
use Database\Seeders\Core\CoreSettingsSeeder;

beforeEach(fn () => $this->seed(CoreSettingsSeeder::class));

it('seeds every spec 02 group with valid defaults', function (): void {
    $definitions = SettingDefinition::query()->get();

    expect($definitions->pluck('group')->unique()->sort()->values()->all())->toEqual(collect([
        'api', 'billing', 'branding', 'email', 'features', 'general', 'integrations', 'lists', 'localisation', 'messaging', 'notifications', 'ops',
        'platform', 'privacy', 'pwa', 'records', 'recurring', 'scheduling', 'security', 'sms', 'terminology', 'workflows',
    ])->sort()->values()->all());

    $validator = resolve(SettingValidator::class);
    foreach ($definitions as $definition) {
        if ($definition->default_value !== null) {
            $validator->validate($definition, $definition->default_value);
        }
        Settings::platform()->get($definition->key); // every default casts
    }
    expect($definitions->every(fn ($d): bool => $d->scopes_allowed !== []))->toBeTrue()
        ->and($definitions->where('is_secret', true)->every(fn ($d): bool => ! $d->is_public))->toBeTrue();
});

it('keeps platform edits when re-run and adds only missing rows', function (): void {
    SettingDefinition::query()->where('key', 'sms.max_segments')->update(['default_value' => json_encode(5)]);
    SettingDefinition::query()->where('key', 'sms.flash_allowed')->delete();
    $count = SettingDefinition::query()->count();

    $this->seed(CoreSettingsSeeder::class);

    expect(SettingDefinition::query()->count())->toBe($count + 1)
        ->and(SettingDefinition::query()->where('key', 'sms.max_segments')->value('default_value'))->toBe(5);
});

it('exposes the product name as a platform setting', function (): void {
    expect(Settings::platform()->get('platform.product_name')->string())->not->toBe('')
        ->and(Settings::definition('platform.product_name')->is_public)->toBeTrue();
});
