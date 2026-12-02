<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Membership;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it('sends a single-workspace user straight to its dashboard after login', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'solo']);
    $user = User::factory()->memberOf($tenant)->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/workspaces');
    $this->get('/workspaces')->assertRedirect('/t/solo/dashboard');

    expect($user->fresh()?->last_login_at)->not->toBeNull()
        ->and($user->fresh()?->last_login_ip)->toBe('127.0.0.1');
});

it('lets a multi-workspace user choose and remembers the last workspace', function (): void {
    $a = Tenant::factory()->create(['slug' => 'alpha', 'name' => 'Alpha Clinic']);
    $b = Tenant::factory()->create(['slug' => 'beta', 'name' => 'Beta Salon']);
    $user = User::factory()->memberOf($a)->memberOf($b)->create();

    $this->actingAs($user)->get('/workspaces')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('workspaces/index')
            ->has('workspaces', 2)
            ->where('workspaces.0.slug', 'alpha'));

    $this->post('/workspaces/beta/switch')->assertRedirect('/t/beta/dashboard');
    expect($user->fresh()?->last_tenant_id)->toBe($b->id);

    $this->get('/workspaces')->assertRedirect('/t/beta/dashboard');
    $this->get('/workspaces?choose=1')->assertOk();
});

it('only shows active memberships in accessible tenants', function (): void {
    $user = User::factory()->create();
    Membership::factory()->for($user)->for(Tenant::factory()->create())->disabled()->create();
    Membership::factory()->for($user)->for(Tenant::factory()->suspended()->create())->create();
    Membership::factory()->for($user)->for(Tenant::factory()->create())->invited()->create();

    $this->actingAs($user)->get('/workspaces')
        ->assertInertia(fn (Assert $page): Assert => $page->component('workspaces/index')->has('workspaces', 0));
});

it('refuses tenant pages and switching for non-members', function (): void {
    $mine = Tenant::factory()->create(['slug' => 'mine']);
    Tenant::factory()->create(['slug' => 'theirs']);
    $user = User::factory()->memberOf($mine)->create();

    $this->actingAs($user)->get('/t/theirs/dashboard')->assertForbidden();
    $this->post('/workspaces/theirs/switch')->assertForbidden();
    $this->get('/t/mine/dashboard')->assertOk();
});

it('shares the current tenant and workspace list with the frontend', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'shared']);
    $other = Tenant::factory()->create();
    $user = User::factory()->memberOf($tenant)->memberOf($other)->create();

    $this->actingAs($user)->get('/t/shared/dashboard')
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('tenant.slug', 'shared')
            ->where('tenant.in_context', true)
            ->has('workspaces', 2));

    expect($user->fresh()?->last_tenant_id)->toBe($tenant->id);

    $this->get('/settings/profile')
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('tenant.slug', 'shared')
            ->where('tenant.in_context', false));
});

it('records membership activity at most once per touch window', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'touch']);
    $user = User::factory()->memberOf($tenant)->create();

    $this->actingAs($user)->get('/t/touch/dashboard')->assertOk();
    $first = $user->membershipIn($tenant)?->last_active_at;

    $this->travel(1)->minutes();
    $this->get('/t/touch/dashboard');
    expect($user->membershipIn($tenant)?->last_active_at?->equalTo($first))->toBeTrue();

    $this->travel(10)->minutes();
    $this->get('/t/touch/dashboard');
    expect($user->membershipIn($tenant)?->last_active_at?->gt($first))->toBeTrue();
});

it('keeps a user in two tenants scoped to the active tenant', function (): void {
    $a = Tenant::factory()->create(['slug' => 'ta']);
    $b = Tenant::factory()->create(['slug' => 'tb']);
    Branch::factory()->for($a)->count(2)->create();
    Branch::factory()->for($b)->count(3)->create();
    $user = User::factory()->memberOf($a)->memberOf($b)->create();

    Route::middleware(['web', 'auth', 'tenant', 'tenant.member'])->get('t/{tenant}/branch-count', fn (): array => ['count' => Branch::query()->count()]);

    $this->actingAs($user)->getJson('/t/ta/branch-count')->assertExactJson(['count' => 2]);
    $this->getJson('/t/tb/branch-count')->assertExactJson(['count' => 3]);
});

it('blocks disabled users from signing in and from tenant pages', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'dis']);
    $user = User::factory()->disabled()->memberOf($tenant)->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->assertGuest();

    $this->actingAs($user)->get('/t/dis/dashboard')->assertRedirect('/login');
});

it('knows branch restrictions on memberships', function (): void {
    $membership = Membership::factory()->restrictedTo(['b1', 'b2'])->make();

    expect($membership->canAccessBranch('b1'))->toBeTrue()
        ->and($membership->canAccessBranch('b3'))->toBeFalse()
        ->and(Membership::factory()->make()->canAccessBranch('anything'))->toBeTrue();
});
