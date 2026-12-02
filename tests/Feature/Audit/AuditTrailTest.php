<?php

declare(strict_types=1);

use App\Domain\Audit\Models\Activity;
use App\Domain\Identity\Models\Role;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->artisan('remindwise:permissions-sync');
    $this->tenant = Tenant::factory()->create(['slug' => 'aud']);
    $this->admin = User::factory()->memberOf($this->tenant)->create(['name' => 'Audit Admin']);
    $this->run = fn (Closure $c): mixed => resolve(CurrentTenant::class)->runAs($this->tenant, $c);
    ($this->run)(function (): void {
        $role = Role::factory()->create(['name' => 'Admin']);
        $role->givePermissionTo(['audit.view', 'settings.manage', 'roles.manage', 'users.manage']);
        $this->admin->assignRole($role);
    });
    Activity::query()->delete();
});

it('records model changes with old and new values, scoped to the tenant', function (): void {
    $this->actingAs($this->admin)->post('/t/aud/branches', [
        'code' => 'CBD', 'name' => 'CBD', 'is_default' => false, 'is_active' => true,
    ]);
    $branch = Branch::acrossTenants()->firstOrFail();
    $this->put("/t/aud/branches/{$branch->id}", ['code' => 'CBD', 'name' => 'CBD Clinic', 'is_default' => true, 'is_active' => true]);

    $updated = Activity::query()->where('event', 'updated')->where('subject_id', $branch->id)->firstOrFail();

    expect($updated->tenant_id)->toBe($this->tenant->id)
        ->and($updated->causer_id)->toBe($this->admin->id)
        ->and($updated->diff())->toBe(['old' => ['name' => 'CBD'], 'new' => ['name' => 'CBD Clinic']])
        ->and($updated->ip_address)->toBe('127.0.0.1')
        ->and($updated->correlation_id)->not->toBeNull();
});

it('never logs secrets or sign-in bookkeeping', function (): void {
    $this->admin->update(['password' => 'Another-Passw0rd', 'name' => 'Renamed']);

    $entry = Activity::query()->where('subject_id', $this->admin->id)->where('event', 'updated')->firstOrFail();
    expect(array_keys($entry->diff()['new']))->toBe(['name']);

    $this->admin->forceFill(['last_login_at' => now()])->save();
    expect(Activity::query()->where('subject_id', $this->admin->id)->where('event', 'updated')->count())->toBe(1);
});

it('records permission changes, sign-ins and failed attempts', function (): void {
    $role = ($this->run)(fn (): Role => Role::query()->where('name', 'Admin')->firstOrFail());
    $this->actingAs($this->admin)->put("/t/aud/roles/{$role->id}", ['name' => 'Admin', 'permissions' => ['audit.view', 'reports.view']]);

    $perm = Activity::query()->where('event', 'permissions_changed')->firstOrFail();
    expect($perm->diff()['new']['permissions'])->toBe(['audit.view', 'reports.view']);

    auth()->logout();
    $this->post('/login', ['email' => $this->admin->email, 'password' => 'wrong']);
    $this->post('/login', ['email' => $this->admin->email, 'password' => 'password']);

    expect(Activity::query()->where('event', 'login_failed')->count())->toBe(1)
        ->and(Activity::query()->where('event', 'login')->where('causer_id', $this->admin->id)->count())->toBe(1)
        ->and(Activity::query()->where('event', 'logout')->count())->toBe(1);
    expect(json_encode(Activity::query()->where('event', 'login_failed')->firstOrFail()->properties))->not->toContain($this->admin->email);
});

it('tags actions performed during impersonation', function (): void {
    $operator = PlatformUser::factory()->create(['name' => 'Ops']);
    $this->actingAs($operator, 'platform')->post("/platform/tenants/{$this->tenant->id}/impersonate", [
        'user_id' => $this->admin->id, 'reason' => 'Fixing a branch for the customer', 'minutes' => 10,
    ]);
    $this->post('/t/aud/branches', ['code' => 'IMP', 'name' => 'Impersonated', 'is_default' => false, 'is_active' => true]);

    $created = Activity::query()->where('event', 'created')->where('subject_type', Branch::class)->firstOrFail();
    expect($created->impersonated_by)->toBe($operator->id)
        ->and(Activity::query()->where('event', 'impersonation_started')->where('tenant_id', $this->tenant->id)->exists())->toBeTrue();
});

it('shows the audit viewer with filters and hides other tenants', function (): void {
    $other = Tenant::factory()->create();
    resolve(CurrentTenant::class)->runAs($other, fn () => Branch::factory()->create(['name' => 'Foreign']));
    ($this->run)(fn () => Branch::factory()->create(['name' => 'Mine']));

    $this->actingAs($this->admin)->get('/t/aud/audit?subject_type=Branch')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('audit/index')
            ->has('entries.data', 1)
            ->where('entries.data.0.subject_type', 'Branch')
            ->where('entries.data.0.diff.new.name', 'Mine'));

    $this->get('/t/aud/audit?event=nope')->assertInertia(fn (Assert $page): Assert => $page->has('entries.data', 0));
    $this->get('/t/aud/audit?subject_type=Bad;Type')->assertSessionHasErrors('subject_type');
});

it('restricts the audit viewers', function (): void {
    $plain = User::factory()->memberOf($this->tenant)->create();
    $this->actingAs($plain)->get('/t/aud/audit')->assertForbidden();

    $this->actingAs(PlatformUser::factory()->create(), 'platform')->get('/platform/audit')->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('platform/audit'));
});

it('audits tenant status changes with the reason', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform')
        ->put("/platform/tenants/{$this->tenant->id}/status", ['status' => 'suspended', 'reason' => 'Unpaid invoice']);

    $entry = Activity::query()->where('event', 'status_changed')->firstOrFail();
    expect($entry->tenant_id)->toBe($this->tenant->id)
        ->and($entry->diff())->toBe(['old' => ['status' => 'active'], 'new' => ['status' => 'suspended']])
        ->and($entry->properties?->get('reason'))->toBe('Unpaid invoice');
});
