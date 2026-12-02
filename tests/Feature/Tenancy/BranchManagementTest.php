<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Role;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->artisan('remindwise:permissions-sync');
    $this->tenant = Tenant::factory()->create(['slug' => 'br']);
    $this->admin = User::factory()->memberOf($this->tenant)->create();
    resolve(CurrentTenant::class)->runAs($this->tenant, function (): void {
        $role = Role::factory()->create();
        $role->givePermissionTo('settings.manage');
        $this->admin->assignRole($role);
    });
});

/** @return array<string, mixed> */
function branchPayload(array $overrides = []): array
{
    return array_merge([
        'code' => 'wst', 'name' => 'Westlands', 'phone' => '+254 712 345678', 'email' => 'westlands@example.com',
        'address_line' => 'Sarit Centre', 'town' => 'Nairobi', 'county' => 'Nairobi',
        'latitude' => -1.2611, 'longitude' => 36.8028, 'map_url' => null, 'timezone' => null,
        'is_default' => false, 'is_active' => true,
    ], $overrides);
}

it('creates the first branch as default and lists branches', function (): void {
    $this->actingAs($this->admin)->post('/t/br/branches', branchPayload())->assertRedirect('/t/br/branches');

    $branch = Branch::acrossTenants()->firstOrFail();
    expect($branch->code)->toBe('WST')->and($branch->is_default)->toBeTrue()->and($branch->tenant_id)->toBe($this->tenant->id);

    $this->get('/t/br/branches')->assertInertia(fn (Assert $page): Assert => $page
        ->component('branches/index')
        ->where('branches.0.code', 'WST')
        ->where('branches.0.latitude', -1.2611));
});

it('switches the default branch and guards default rules', function (): void {
    $this->actingAs($this->admin)->post('/t/br/branches', branchPayload());
    $this->post('/t/br/branches', branchPayload(['code' => 'CBD', 'name' => 'CBD']));
    [$first, $second] = Branch::acrossTenants()->oldest()->get()->all();

    $this->put("/t/br/branches/{$second->id}", branchPayload(['code' => 'CBD', 'name' => 'CBD', 'is_default' => true]))->assertSessionHasNoErrors();
    expect($first->fresh()?->is_default)->toBeFalse()->and($second->fresh()?->is_default)->toBeTrue();

    $this->put("/t/br/branches/{$second->id}", branchPayload(['code' => 'CBD', 'is_default' => false]))->assertSessionHasErrors('is_default');
    $this->put("/t/br/branches/{$second->id}", branchPayload(['code' => 'CBD', 'is_default' => true, 'is_active' => false]))->assertSessionHasErrors('is_active');
    $this->delete("/t/br/branches/{$second->id}")->assertSessionHasErrors('branch');

    $this->delete("/t/br/branches/{$first->id}")->assertRedirect();
    expect(Branch::acrossTenants()->find($first->id))->toBeNull()
        ->and(Branch::acrossTenants()->withTrashed()->find($first->id))->not->toBeNull();
});

it('validates branch fields', function (): void {
    $this->actingAs($this->admin)->post('/t/br/branches', branchPayload())->assertSessionHasNoErrors();

    $this->post('/t/br/branches', branchPayload([
        'code' => 'wst', 'latitude' => 120, 'longitude' => null, 'timezone' => 'Mars/Olympus', 'email' => 'bad', 'map_url' => 'http://insecure.example',
    ]))->assertSessionHasErrors(['code', 'latitude', 'longitude', 'timezone', 'email', 'map_url']);
});

it('forbids branch management without settings.manage', function (): void {
    $plain = User::factory()->memberOf($this->tenant)->create();

    $this->actingAs($plain)->get('/t/br/branches')->assertForbidden();
    $this->post('/t/br/branches', branchPayload())->assertForbidden();
});
