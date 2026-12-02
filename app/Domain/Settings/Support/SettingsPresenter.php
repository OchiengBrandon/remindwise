<?php

declare(strict_types=1);

namespace App\Domain\Settings\Support;

use App\Domain\Settings\Contracts\SettingStore;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Services\ScopedSettings;
use Closure;
use Laravel\Pennant\Feature;

/**
 * Builds the editor rows for one scope (spec 02 §5): definitions allowed at the scope, visible to the
 * viewer and not hidden by a feature flag, with the value stored here, the effective value and where
 * it comes from. Secrets only ever leave as masks.
 */
final readonly class SettingsPresenter
{
    public function __construct(private SettingStore $store, private SecretValues $secrets) {}

    /**
     * @param  Closure(SettingDefinition): bool  $visible
     * @param  list<string>  $activeFeatures
     * @return list<array<string, mixed>>
     */
    public function rows(Scope $scope, ScopedSettings $context, Closure $visible, array $activeFeatures): array
    {
        $locale = app()->getLocale();
        $stored = $this->store->values($scope);
        $rows = [];

        foreach ($this->store->definitions() as $key => $definition) {
            if (! $definition->allowsScope($scope->type) || ! $visible($definition)) {
                continue;
            }
            if ($definition->requires_feature !== null && ! in_array($definition->requires_feature, $activeFeatures, true)) {
                continue;
            }

            $secret = $definition->isSecret();
            $hasValue = array_key_exists($key, $stored);
            $here = $hasValue ? ($secret ? $this->secrets->decrypt($stored[$key], $key) : $stored[$key]) : null;
            $resolved = $context->get($key);

            $rows[] = [
                'key' => $key,
                'group' => $definition->group,
                'section' => $definition->section,
                'label' => $definition->labelFor($locale),
                'description' => $definition->descriptionFor($locale),
                'type' => $definition->type->value,
                'options' => $definition->options ?? (object) [],
                'ui_hint' => $definition->ui_hint ?? (object) [],
                'secret' => $secret,
                'has_value' => $hasValue,
                'value' => $secret ? SecretValues::mask($here) : $here,
                'effective' => $resolved->jsonSerialize()['value'],
                'source' => $resolved->source?->type->value ?? 'default',
                'source_id' => $resolved->source?->id,
            ];
        }

        return $rows;
    }

    /** @return list<string> */
    public static function activeFeatures(mixed $tenant): array
    {
        $scope = Feature::for($tenant);

        return array_values(array_filter(Feature::defined(), $scope->active(...)));
    }
}
