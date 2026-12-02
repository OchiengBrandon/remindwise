<?php

declare(strict_types=1);

namespace App\Domain\Settings\Contracts;

use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Support\Scope;

/**
 * Raw storage behind the Settings service. The database implementation is wrapped by a cache
 * decorator per runtime mode (M02-T03); every write goes through `put`/`forget` so caches bust.
 */
interface SettingStore
{
    /** @return array<string, SettingDefinition> active definitions keyed by key */
    public function definitions(): array;

    /** @return array<string, mixed> stored raw values at one scope, keyed by definition key */
    public function values(Scope $scope): array;

    public function put(string $key, Scope $scope, mixed $raw, ?string $updatedBy): void;

    public function forget(string $key, Scope $scope): void;

    /** Called after definitions change (seeders, platform edits). */
    public function flushDefinitions(): void;
}
