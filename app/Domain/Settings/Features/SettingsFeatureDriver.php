<?php

declare(strict_types=1);

namespace App\Domain\Settings\Features;

use App\Domain\Platform\Models\Plan;
use App\Domain\Settings\Contracts\SettingStore;
use App\Domain\Settings\Services\SettingsService;
use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Tenant;
use Laravel\Pennant\Contracts\DefinesFeaturesExternally;
use Laravel\Pennant\Contracts\Driver;

/**
 * Pennant driver over settings (spec 02 §4): `Feature::for($tenant)->active('workflows')` is
 * `features.workflows` resolved at tenant scope AND allowed by the tenant's plan
 * (`plans.limits.features.workflows`, absent = allowed). The platform scope (null) reads the
 * platform value. Features are whatever `features.*` definitions exist — no code list.
 */
final class SettingsFeatureDriver implements DefinesFeaturesExternally, Driver
{
    public const string PREFIX = 'features.';

    /** @var array<string, callable> resolvers registered through Feature::define() for non-setting features */
    private array $resolvers = [];

    public function define(string $feature, callable $resolver): void
    {
        $this->resolvers[$feature] = $resolver;
    }

    /** @return list<string> */
    public function defined(): array
    {
        return array_values(array_unique([...$this->settingFeatures(), ...array_keys($this->resolvers)]));
    }

    /** @return list<string> */
    public function definedFeaturesForScope(mixed $scope): array
    {
        return $this->defined();
    }

    public function getAll(array $features): array
    {
        $results = [];
        foreach ($features as $feature => $scopes) {
            $results[$feature] = array_map(fn (mixed $scope): mixed => $this->get($feature, $scope), $scopes);
        }

        return $results;
    }

    public function get(string $feature, mixed $scope): mixed
    {
        $tenant = $scope instanceof Tenant ? $scope : null;

        if (! in_array($feature, $this->settingFeatures(), true)) {
            return isset($this->resolvers[$feature]) ? ($this->resolvers[$feature])($scope) : false;
        }

        $settings = resolve(SettingsService::class);
        $on = (bool) ($tenant instanceof Tenant ? $settings->for($tenant) : $settings->platform())->value(self::PREFIX.$feature);

        return $on && (! $tenant instanceof Tenant || $this->planAllows($tenant, $feature));
    }

    public function set(string $feature, mixed $scope, mixed $value): void
    {
        resolve(SettingsService::class)->set(self::PREFIX.$feature, (bool) $value, $scope instanceof Tenant ? Scope::tenant($scope) : Scope::platform());
    }

    /** Platform default for every tenant that has no override of its own. */
    public function setForAllScopes(string $feature, mixed $value): void
    {
        resolve(SettingsService::class)->set(self::PREFIX.$feature, (bool) $value, Scope::platform());
    }

    public function delete(string $feature, mixed $scope): void
    {
        resolve(SettingsService::class)->reset(self::PREFIX.$feature, $scope instanceof Tenant ? Scope::tenant($scope) : Scope::platform());
    }

    /**
     * Values live in settings and are never purged by Pennant.
     *
     * @param  list<string>|null  $features
     */
    public function purge(?array $features): void {}

    private function planAllows(Tenant $tenant, string $feature): bool
    {
        $plan = $tenant->relationLoaded('plan') ? $tenant->plan : ($tenant->plan_id === null ? null : Plan::query()->find($tenant->plan_id));
        $limits = $plan?->limits;
        $features = is_array($limits) ? ($limits['features'] ?? null) : null;

        return ! is_array($features) || ! array_key_exists($feature, $features) || (bool) $features[$feature];
    }

    /** @return list<string> */
    private function settingFeatures(): array
    {
        $keys = [];
        // Resolved per call: the store is request-scoped, the Pennant manager is not.
        foreach (array_keys(resolve(SettingStore::class)->definitions()) as $key) {
            if (str_starts_with((string) $key, self::PREFIX)) {
                $keys[] = substr((string) $key, strlen(self::PREFIX));
            }
        }

        return $keys;
    }
}
