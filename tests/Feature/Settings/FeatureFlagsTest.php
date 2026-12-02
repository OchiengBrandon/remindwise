<?php

declare(strict_types=1);

use App\Domain\Platform\Enums\PlatformRole;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Settings\Enums\SettingType;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Facades\Settings;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

beforeEach(function (): void {
    // Start from two known flags instead of the seeded catalogue.
    SettingDefinition::query()->where('key', 'like', 'features.%')->delete();
    foreach (['workflows' => true, 'campaigns' => false] as $key => $default) {
        SettingDefinition::factory()->ofType(SettingType::Bool, $default)->scopes(['platform', 'tenant'])->create([
            'key' => 'features.'.$key, 'group' => 'features', 'label' => ['en' => ucfirst($key), 'sw' => ucfirst($key)],
        ]);
    }
    $this->tenant = Tenant::factory()->create(['slug' => 'ff']);
});

it('reads flags from features.* settings at tenant scope', function (): void {
    expect(Feature::for($this->tenant)->active('workflows'))->toBeTrue()
        ->and(Feature::for($this->tenant)->active('campaigns'))->toBeFalse()
        ->and(Feature::defined())->toEqualCanonicalizing(['workflows', 'campaigns']);

    Settings::set('features.campaigns', true, Scope::tenant($this->tenant));
    Settings::set('features.workflows', false, Scope::platform());

    expect(Feature::for($this->tenant)->active('campaigns'))->toBeTrue()
        ->and(Feature::for($this->tenant)->active('workflows'))->toBeFalse()
        ->and(Feature::for(Tenant::factory()->create())->active('campaigns'))->toBeFalse();
});

it('lets the plan switch features off', function (): void {
    $plan = Plan::factory()->create(['limits' => ['api_access' => false, 'integrations' => [], 'features' => ['workflows' => false]]]);
    $this->tenant->update(['plan_id' => $plan->id]);
    Settings::set('features.workflows', true, Scope::tenant($this->tenant));

    expect(Feature::for($this->tenant->fresh())->active('workflows'))->toBeFalse()
        ->and(Feature::for($this->tenant->fresh())->active('campaigns'))->toBeFalse();
});

it('writes activations through to settings', function (): void {
    Feature::for($this->tenant)->activate('campaigns');
    expect(Settings::for($this->tenant)->get('features.campaigns')->bool())->toBeTrue();

    Feature::for($this->tenant)->forget('campaigns');
    expect(Settings::for($this->tenant)->get('features.campaigns')->isDefault())->toBeTrue();

    Feature::activateForEveryone('campaigns');
    expect(Feature::for(Tenant::factory()->create())->active('campaigns'))->toBeTrue();
});

it('treats unknown features as off', function (): void {
    expect(Feature::for($this->tenant)->active('teleportation'))->toBeFalse();
});

it('guards routes with the feature middleware and shares active flags', function (): void {
    Route::middleware(['web', 'auth:web', 'tenant', 'tenant.member', 'feature:campaigns'])->get('t/{tenant}/ff-test', fn (): string => 'ok');
    $user = User::factory()->memberOf($this->tenant)->create();

    $this->actingAs($user)->get('/t/ff/ff-test')->assertNotFound();
    Settings::set('features.campaigns', true, Scope::tenant($this->tenant));
    $this->actingAs($user)->get('/t/ff/ff-test')->assertOk();

    $this->actingAs($user)->get('/t/ff/dashboard')->assertInertia(fn (Assert $page): Assert => $page
        ->where('features', fn ($features): bool => collect($features)->sort()->values()->all() === ['campaigns', 'workflows']));
});

it('reflects a flag change within the same request', function (): void {
    resolve(CurrentTenant::class)->runAs($this->tenant, function (): void {
        expect(Feature::active('campaigns'))->toBeFalse();
        Settings::set('features.campaigns', true, Scope::tenant($this->tenant));
        expect(Feature::active('campaigns'))->toBeTrue();
    });
});

it('offers the feature catalogue on plans and validates plan feature keys', function (): void {
    $operator = PlatformUser::factory()->role(PlatformRole::Owner)->create();
    $this->actingAs($operator, 'platform')->get('/platform/plans')->assertInertia(fn (Assert $page): Assert => $page
        ->has('feature_catalog', 2)
        ->where('feature_catalog', fn ($c): bool => collect($c)->pluck('key')->sort()->values()->all() === ['campaigns', 'workflows']));

    $payload = [
        'key' => 'starter', 'name' => ['en' => 'Starter'], 'description' => null, 'price_minor' => 0, 'currency' => 'KES',
        'billing_period' => 'monthly', 'is_public' => true, 'is_active' => true, 'sort_order' => 0,
        'limits' => ['api_access' => false, 'integrations' => [], 'features' => ['campaigns' => false, 'warp' => true]],
    ];
    $this->actingAs($operator, 'platform')->post('/platform/plans', $payload)->assertSessionHasErrors('limits.features');

    $payload['limits']['features'] = ['campaigns' => false];
    $this->actingAs($operator, 'platform')->post('/platform/plans', $payload)->assertSessionHasNoErrors();
    expect(Plan::query()->where('key', 'starter')->sole()->limits['features'])->toBe(['campaigns' => false]);
});
