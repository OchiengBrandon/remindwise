<?php

declare(strict_types=1);

use App\Domain\Identity\Contracts\SecuritySettings;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\PermissionLabel;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Permissions\PermissionRegistry;
use App\Domain\Identity\Support\ConfigSecuritySettings;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    $this->artisan('remindwise:permissions-sync')->assertSuccessful();
});

it('syncs the registered permissions and labels idempotently', function (): void {
    $registry = resolve(PermissionRegistry::class);

    expect(Permission::query()->count())->toBe(count($registry->names()))
        ->and($registry->has('workflows.publish'))->toBeTrue()
        ->and(PermissionLabel::query()->where('permission_name', 'clinical.view')->first()?->labelFor('sw'))->toBe('Kuona taarifa za kitabibu');

    $this->artisan('remindwise:permissions-sync')->expectsOutputToContain('0 created, 0 removed, 0 labels')->assertSuccessful();
});

it('keeps customised labels and removes permissions that are no longer registered', function (): void {
    PermissionLabel::query()->where('permission_name', 'dashboard.view')->update(['label' => json_encode(['en' => 'See home']), 'is_customised' => true]);
    Permission::query()->create(['name' => 'legacy.thing', 'guard_name' => 'web']);

    $this->artisan('remindwise:permissions-sync')->expectsOutputToContain('1 removed')->assertSuccessful();

    expect(PermissionLabel::query()->where('permission_name', 'dashboard.view')->first()?->labelFor('en'))->toBe('See home')
        ->and(Permission::query()->where('name', 'legacy.thing')->exists())->toBeFalse();
});

it('rejects malformed permission registrations', function (): void {
    expect(fn (): PermissionRegistry => (new PermissionRegistry)->register('NoDots', 'x', ['en' => 'x']))->toThrow(InvalidArgumentException::class)
        ->and(fn (): PermissionRegistry => (new PermissionRegistry)->register('a.b', 'x', ['sw' => 'x']))->toThrow(InvalidArgumentException::class);
});

it('scopes roles and permissions to the tenant (teams mode)', function (): void {
    $a = Tenant::factory()->create(['slug' => 'perm-a']);
    $b = Tenant::factory()->create(['slug' => 'perm-b']);
    $user = User::factory()->memberOf($a)->memberOf($b)->create();
    $current = resolve(CurrentTenant::class);

    $current->runAs($a, function () use ($user): void {
        $role = Role::factory()->create(['name' => 'Receptionist']);
        $role->givePermissionTo('messages.send');
        $user->assignRole($role);
    });

    $current->runAs($a, function () use ($user): void {
        $user->unsetRelation('roles')->unsetRelation('permissions');
        expect($user->hasRole('Receptionist'))->toBeTrue()
            ->and($user->can('messages.send'))->toBeTrue();
    });

    $current->runAs($b, function () use ($user): void {
        $user->unsetRelation('roles')->unsetRelation('permissions');
        expect($user->hasRole('Receptionist'))->toBeFalse()
            ->and($user->can('messages.send'))->toBeFalse()
            ->and(Role::query()->count())->toBe(0);
    });
});

it('lets workspace owners do everything in their tenant only', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'owned']);
    $owner = User::factory()->create();
    Membership::factory()->for($owner)->for($tenant)->owner()->create();

    Route::middleware(['web', 'auth', 'tenant', 'tenant.member'])
        ->get('t/{tenant}/can-billing', fn (): array => ['can' => Gate::allows('billing.manage')]);

    $this->actingAs($owner)->getJson('/t/owned/can-billing')->assertExactJson(['can' => true]);
    expect(Gate::forUser($owner)->allows('billing.manage'))->toBeFalse();
});

it('forces two-factor for configured roles', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'tfa']);
    $user = User::factory()->memberOf($tenant)->create();

    resolve(CurrentTenant::class)->runAs($tenant, function () use ($user): void {
        $user->assignRole(Role::factory()->create(['name' => 'Clinic Admin']));
    });

    config(['remindwise.security.require_2fa_roles' => ['Clinic Admin']]);
    app()->instance(SecuritySettings::class, new ConfigSecuritySettings);

    $this->actingAs($user)->get('/t/tfa/dashboard')->assertRedirect(route('security.edit'));

    $user->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
    $this->get('/t/tfa/dashboard')->assertOk();
});
