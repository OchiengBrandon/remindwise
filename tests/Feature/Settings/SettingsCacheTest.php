<?php

declare(strict_types=1);

use App\Domain\Settings\Contracts\SettingStore;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Services\SettingsService;
use App\Domain\Settings\Support\CachedSettingStore;
use App\Domain\Settings\Support\DatabaseSettingStore;
use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Runtime\RuntimeMode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** A fresh store + service pair, like a separate PHP process sharing the same cache. */
function settingsProcess(string $cacheStore, RuntimeMode $mode): array
{
    $store = new CachedSettingStore(new DatabaseSettingStore, Cache::store($cacheStore), $mode, 3600);
    app()->instance(SettingStore::class, $store);
    app()->forgetScopedInstances();
    app()->instance(SettingStore::class, $store);

    return [$store, resolve(SettingsService::class)];
}

dataset('cache modes', [
    'vps with tags (array store)' => ['array', RuntimeMode::Vps, true],
    'shared, versioned keys (database store)' => ['database', RuntimeMode::Shared, false],
    'vps on a store without tags falls back to versions' => ['database', RuntimeMode::Vps, false],
]);

it('serves repeated reads from the cache', function (string $cacheStore, RuntimeMode $mode, bool $tags): void {
    SettingDefinition::factory()->create(['key' => 'demo.cached', 'default_value' => 'd']);
    $tenant = Tenant::factory()->create();
    [$store, $settings] = settingsProcess($cacheStore, $mode);
    expect($store->usesTags())->toBe($tags);

    expect($settings->for($tenant)->get('demo.cached')->value())->toBe('d');

    DB::enableQueryLog();
    DB::flushQueryLog();
    [, $again] = settingsProcess($cacheStore, $mode);
    expect($again->for($tenant)->get('demo.cached')->value())->toBe('d');
    $settingQueries = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'setting_'));
    expect($settingQueries)->toBeEmpty();
})->with('cache modes');

it('reflects a change made by another process immediately', function (string $cacheStore, RuntimeMode $mode): void {
    SettingDefinition::factory()->create(['key' => 'demo.busted', 'default_value' => 'd']);
    $tenant = Tenant::factory()->create();

    [, $reader] = settingsProcess($cacheStore, $mode);
    expect($reader->for($tenant)->get('demo.busted')->value())->toBe('d');

    [, $writer] = settingsProcess($cacheStore, $mode);
    $writer->set('demo.busted', 'tenant value', Scope::tenant($tenant));

    [, $nextRequest] = settingsProcess($cacheStore, $mode);
    expect($nextRequest->for($tenant)->get('demo.busted')->value())->toBe('tenant value');

    $writer->reset('demo.busted', Scope::tenant($tenant));
    [, $afterReset] = settingsProcess($cacheStore, $mode);
    expect($afterReset->for($tenant)->get('demo.busted')->value())->toBe('d');
})->with('cache modes');

it('only busts the scope that changed', function (): void {
    SettingDefinition::factory()->create(['key' => 'demo.scoped', 'default_value' => 'd']);
    [$a, $b] = [Tenant::factory()->create(), Tenant::factory()->create()];
    [, $settings] = settingsProcess('database', RuntimeMode::Shared);
    $settings->for($a)->get('demo.scoped');
    $settings->for($b)->get('demo.scoped');

    $settings->set('demo.scoped', 'a', Scope::tenant($a));

    expect(Cache::store('database')->get('settings:version:'.Scope::tenant($a)->key()))->toBe(2)
        ->and(Cache::store('database')->get('settings:version:'.Scope::tenant($b)->key()))->toBeNull();
});

it('refreshes the cached catalogue when definitions change', function (string $cacheStore, RuntimeMode $mode): void {
    [, $settings] = settingsProcess($cacheStore, $mode);
    $definition = SettingDefinition::factory()->create(['key' => 'demo.catalogue', 'default_value' => 'old']);
    expect($settings->platform()->get('demo.catalogue')->value())->toBe('old');

    $definition->update(['default_value' => 'new']);
    [, $next] = settingsProcess($cacheStore, $mode);
    expect($next->platform()->get('demo.catalogue')->value())->toBe('new');
})->with('cache modes');
