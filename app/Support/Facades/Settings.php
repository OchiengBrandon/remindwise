<?php

declare(strict_types=1);

namespace App\Support\Facades;

use App\Domain\Settings\Data\ResolvedSetting;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Services\ScopedSettings;
use App\Domain\Settings\Services\SettingsService;
use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Facade;

/**
 * @method static ScopedSettings for(Tenant|string|null $tenant = null, Branch|string|null $branch = null, User|string|null $user = null)
 * @method static ScopedSettings platform()
 * @method static ScopedSettings current()
 * @method static ResolvedSetting get(string $key)
 * @method static mixed value(string $key)
 * @method static list<array{scope: string, scope_id: string|null, allowed: bool, present: bool, value: mixed, winner: bool}> explain(string $key)
 * @method static SettingDefinition definition(string $key)
 * @method static void set(string $key, mixed $value, Scope $scope, ?string $reason = null)
 * @method static void reset(string $key, Scope $scope, ?string $reason = null)
 * @method static void refresh()
 *
 * @see SettingsService
 */
final class Settings extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return SettingsService::class;
    }
}
