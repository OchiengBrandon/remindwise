<?php

declare(strict_types=1);

namespace App\Domain\Settings\Services;

use App\Domain\Settings\Contracts\SettingStore;
use App\Domain\Settings\Data\ResolvedSetting;
use App\Domain\Settings\Exceptions\UnknownSetting;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Support\Scope;
use App\Domain\Settings\Support\SecretValues;
use App\Domain\Settings\Support\SettingCaster;

/**
 * Settings as seen from one context (secrets decrypted only inside `get()`): user → branch → tenant → platform → definition default
 * (spec 02 §1). Scope values are loaded once per scope and reused for every key.
 */
final class ScopedSettings
{
    /** @var array<string, array<string, mixed>> */
    private array $loaded = [];

    /** @param list<Scope> $chain most specific first */
    public function __construct(
        private readonly SettingStore $store,
        private readonly SettingCaster $caster,
        private readonly SecretValues $secrets,
        private readonly array $chain,
    ) {}

    /** @return list<Scope> */
    public function chain(): array
    {
        return $this->chain;
    }

    public function get(string $key): ResolvedSetting
    {
        $definition = $this->definition($key);

        foreach ($this->chain as $scope) {
            if (! $definition->allowsScope($scope->type)) {
                continue;
            }
            $values = $this->valuesAt($scope);
            if (array_key_exists($key, $values)) {
                $raw = $definition->isSecret() ? $this->secrets->decrypt($values[$key], $key) : $values[$key];

                return new ResolvedSetting($definition, $this->caster->cast($definition, $raw), $scope);
            }
        }

        return new ResolvedSetting($definition, $this->caster->cast($definition, $definition->default_value), null);
    }

    public function value(string $key): mixed
    {
        return $this->get($key)->value();
    }

    /**
     * Where a value comes from: each level of the chain with its stored raw value, then the default.
     *
     * @return list<array{scope: string, scope_id: string|null, allowed: bool, present: bool, value: mixed, winner: bool}>
     */
    public function explain(string $key): array
    {
        $definition = $this->definition($key);
        $rows = [];
        $won = false;

        foreach ($this->chain as $scope) {
            $allowed = $definition->allowsScope($scope->type);
            $values = $allowed ? $this->valuesAt($scope) : [];
            $present = array_key_exists($key, $values);
            $winner = $present && ! $won;
            $won = $won || $present;
            $value = $present ? $values[$key] : null;
            if ($present && $definition->isSecret()) {
                $value = SecretValues::mask($this->secrets->decrypt($value, $key));
            }
            $rows[] = ['scope' => $scope->type->value, 'scope_id' => $scope->id, 'allowed' => $allowed, 'present' => $present, 'value' => $value, 'winner' => $winner];
        }

        $default = $definition->isSecret() ? SecretValues::mask($definition->default_value) : $definition->default_value;
        $rows[] = ['scope' => 'default', 'scope_id' => null, 'allowed' => true, 'present' => true, 'value' => $default, 'winner' => ! $won];

        return $rows;
    }

    /**
     * Every active setting resolved for this context, optionally filtered.
     *
     * @param  (callable(SettingDefinition): bool)|null  $filter
     * @return array<string, ResolvedSetting>
     */
    public function all(?callable $filter = null): array
    {
        $out = [];
        foreach ($this->store->definitions() as $key => $definition) {
            if ($filter === null || $filter($definition)) {
                $out[$key] = $this->get($key);
            }
        }

        return $out;
    }

    public function definition(string $key): SettingDefinition
    {
        return $this->store->definitions()[$key] ?? throw UnknownSetting::key($key);
    }

    /** @return array<string, mixed> */
    private function valuesAt(Scope $scope): array
    {
        return $this->loaded[$scope->key()] ??= $this->store->values($scope);
    }
}
