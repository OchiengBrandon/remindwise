<?php

declare(strict_types=1);

namespace App\Domain\Settings\Support;

use App\Domain\Settings\Contracts\SettingStore;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Models\SettingValue;

final class DatabaseSettingStore implements SettingStore
{
    public function definitions(): array
    {
        return SettingDefinition::query()->active()->orderBy('group')->orderBy('sort_order')->get()->keyBy('key')->all();
    }

    public function values(Scope $scope): array
    {
        return SettingValue::query()->at($scope)->get(['definition_key', 'value'])
            ->mapWithKeys(static fn (SettingValue $v): array => [$v->definition_key => $v->value])
            ->all();
    }

    public function put(string $key, Scope $scope, mixed $raw, ?string $updatedBy): void
    {
        SettingValue::query()->updateOrCreate(
            ['definition_key' => $key, 'scope_type' => $scope->type, 'scope_id' => $scope->storageId()],
            ['value' => $raw, 'updated_by' => $updatedBy],
        );
    }

    public function forget(string $key, Scope $scope): void
    {
        SettingValue::query()->where('definition_key', $key)->at($scope)->delete();
    }

    public function flushDefinitions(): void
    {
        // Nothing cached at this layer.
    }
}
