<?php

declare(strict_types=1);

use App\Domain\Settings\Enums\SettingScope;
use App\Domain\Settings\Enums\SettingType;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Models\SettingValue;
use App\Domain\Settings\Models\SettingValueHistory;
use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Database\QueryException;

it('stores definitions with typed casts and scope rules', function (): void {
    $definition = SettingDefinition::factory()->ofType(SettingType::Int, 3, ['min' => 1, 'max' => 10])->scopes(['platform', 'tenant'])->create([
        'label' => ['en' => 'Max segments', 'sw' => 'Sehemu za juu'],
    ]);

    $fresh = $definition->fresh();
    expect($fresh->type)->toBe(SettingType::Int)
        ->and($fresh->default_value)->toBe(3)
        ->and($fresh->options)->toEqual(['min' => 1, 'max' => 10])
        ->and($fresh->allowsScope(SettingScope::Tenant))->toBeTrue()
        ->and($fresh->allowsScope(SettingScope::User))->toBeFalse()
        ->and($fresh->labelFor('sw'))->toBe('Sehemu za juu')
        ->and($fresh->labelFor('fr'))->toBe('Max segments')
        ->and($fresh->requires_permission)->toBe('settings.manage');
});

it('treats secret-typed definitions as secret', function (): void {
    expect(SettingDefinition::factory()->secret()->make()->isSecret())->toBeTrue()
        ->and(SettingDefinition::factory()->ofType(SettingType::Secret)->make(['is_secret' => false])->isSecret())->toBeTrue()
        ->and(SettingDefinition::factory()->make()->isSecret())->toBeFalse();
});

it('keeps one value per definition and scope, including the platform scope', function (): void {
    $definition = SettingDefinition::factory()->create();
    $tenant = Tenant::factory()->create();

    SettingValue::factory()->forDefinition($definition)->at(Scope::platform())->create(['value' => ['a' => 1]]);
    SettingValue::factory()->forDefinition($definition)->at(Scope::tenant($tenant))->create(['value' => 'x']);

    expect(fn () => SettingValue::factory()->forDefinition($definition)->at(Scope::platform())->create())->toThrow(QueryException::class);

    $platform = SettingValue::query()->at(Scope::platform())->sole();
    expect($platform->value)->toBe(['a' => 1])
        ->and($platform->scope()->equals(Scope::platform()))->toBeTrue()
        ->and(SettingValue::query()->at(Scope::tenant($tenant))->sole()->scope()->id)->toBe($tenant->id)
        ->and($platform->toArray())->not->toHaveKey('value');
});

it('removes values with their definition', function (): void {
    $definition = SettingDefinition::factory()->create();
    SettingValue::factory()->forDefinition($definition)->count(2)->sequence(
        ['scope_type' => 'platform', 'scope_id' => ''],
        ['scope_type' => 'user', 'scope_id' => User::factory()->create()->id],
    )->create();

    $definition->delete();
    expect(SettingValue::query()->count())->toBe(0);
});

it('builds scopes and rejects malformed ones', function (): void {
    expect(Scope::platform()->storageId())->toBe('')
        ->and(Scope::tenant('01JABCDEFGHJKMNPQRSTVWXYZ0')->key())->toBe('tenant:01JABCDEFGHJKMNPQRSTVWXYZ0')
        ->and(SettingScope::chain())->toBe([SettingScope::User, SettingScope::Branch, SettingScope::Tenant, SettingScope::Platform])
        ->and(fn (): Scope => new Scope(SettingScope::Tenant))->toThrow(InvalidArgumentException::class)
        ->and(fn (): Scope => new Scope(SettingScope::Platform, 'x'))->toThrow(InvalidArgumentException::class);
});

it('keeps history append-only', function (): void {
    $row = SettingValueHistory::factory()->create(['old_value' => 'a', 'new_value' => 'b']);

    expect($row->fresh()->new_value)->toBe('b')
        ->and(fn () => $row->update(['new_value' => 'c']))->toThrow(LogicException::class)
        ->and(fn () => $row->delete())->toThrow(LogicException::class);
});
