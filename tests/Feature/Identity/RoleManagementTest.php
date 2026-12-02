<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Role;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->artisan('remindwise:permissions-sync');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->admin = User::factory()->memberOf($this->tenant)->create();
    $this->inTenant = fn (Closure $callback): mixed => resolve(CurrentTenant::class)->runAs($this->tenant, $callback);

    ($this->inTenant)(function (): void {
        $role = Role::factory()->create(['name' => 'Administrator']);
        $role->givePermissionTo('roles.manage');
        $this->admin->assignRole($role);
    });
});

it('lists roles with counts and the grouped permission catalogue', function (): void {
    $this->actingAs($this->admin)->get('/t/acme/roles')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('roles/index')
            ->has('roles', 1)
            ->where('roles.0.users_count', 1)
            ->where('roles.0.permissions', ['roles.manage'])
            ->has('groups.0.permissions')
            ->where('can', ['roles.manage']));
});

it('creates, updates, duplicates and deletes roles', function (): void {
    $this->actingAs($this->admin)->post('/t/acme/roles', [
        'name' => 'Receptionist',
        'description' => 'Front desk',
        'permissions' => ['messages.send', 'appointments.manage'],
    ])->assertRedirect('/t/acme/roles');

    $role = ($this->inTenant)(fn (): Role => Role::query()->where('name', 'Receptionist')->firstOrFail());
    expect($role->permissions->pluck('name')->sort()->values()->all())->toBe(['appointments.manage', 'messages.send'])
        ->and($role->tenant_id)->toBe($this->tenant->id);

    $this->put("/t/acme/roles/{$role->id}", ['name' => 'Front Desk', 'description' => null, 'permissions' => ['messages.send']])
        ->assertRedirect('/t/acme/roles');
    expect($role->fresh()?->name)->toBe('Front Desk');

    $this->post("/t/acme/roles/{$role->id}/duplicate")->assertRedirect();
    $copy = ($this->inTenant)(fn (): ?Role => Role::query()->where('name', 'Front Desk (copy)')->first());
    expect($copy)->not->toBeNull()
        ->and($copy?->permissions->pluck('name')->all())->toBe(['messages.send']);

    $this->delete("/t/acme/roles/{$copy?->id}")->assertRedirect('/t/acme/roles');
    expect(Role::acrossTenants()->whereKey($copy?->id)->exists())->toBeFalse();
});

it('validates names per tenant and only accepts registered permissions', function (): void {
    $this->actingAs($this->admin)
        ->post('/t/acme/roles', ['name' => 'Administrator', 'permissions' => ['made.up']])
        ->assertSessionHasErrors(['name', 'permissions.0']);

    $other = Tenant::factory()->create();
    resolve(CurrentTenant::class)->runAs($other, fn () => Role::factory()->create(['name' => 'Cashier']));

    $this->post('/t/acme/roles', ['name' => 'Cashier', 'permissions' => []])->assertSessionHasNoErrors();
});

it('saves the whole matrix at once and protects locked roles', function (): void {
    [$a, $locked] = ($this->inTenant)(fn (): array => [Role::factory()->create(), Role::factory()->locked()->create()]);

    $this->actingAs($this->admin)
        ->put('/t/acme/roles/matrix', ['roles' => [$a->id => ['reports.view', 'billing.view']]])
        ->assertRedirect('/t/acme/roles');
    expect($a->fresh()?->permissions->pluck('name')->sort()->values()->all())->toBe(['billing.view', 'reports.view']);

    $this->put('/t/acme/roles/matrix', ['roles' => [$locked->id => ['reports.view']]])->assertForbidden();
    $this->put("/t/acme/roles/{$locked->id}", ['name' => 'X', 'permissions' => []])->assertForbidden();
    $this->delete("/t/acme/roles/{$locked->id}")->assertForbidden();
});

it('refuses deleting a role still assigned to users', function (): void {
    $role = ($this->inTenant)(fn (): Role => Role::query()->where('name', 'Administrator')->firstOrFail());

    $this->actingAs($this->admin)->delete("/t/acme/roles/{$role->id}")->assertSessionHasErrors('role');
});

it('denies users without roles.manage and hides other tenants\' roles', function (): void {
    $plain = User::factory()->memberOf($this->tenant)->create();
    $this->actingAs($plain)->get('/t/acme/roles')->assertForbidden();
    $this->post('/t/acme/roles', ['name' => 'X', 'permissions' => []])->assertForbidden();

    $other = Tenant::factory()->create();
    $foreign = resolve(CurrentTenant::class)->runAs($other, fn (): Role => Role::factory()->create());

    $this->actingAs($this->admin)->get("/t/acme/roles/{$foreign->id}/edit")->assertNotFound();
});
