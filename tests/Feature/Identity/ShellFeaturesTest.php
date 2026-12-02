<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\Role;
use App\Domain\Notifications\Support\InAppNotification;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->artisan('remindwise:permissions-sync');
    $this->tenant = Tenant::factory()->create(['slug' => 'shell']);
    $this->user = User::factory()->memberOf($this->tenant)->create(['name' => 'Shell Admin']);
});

it('stores in-app notifications per workspace and marks them read', function (): void {
    $other = Tenant::factory()->create();
    resolve(CurrentTenant::class)->runAs($this->tenant, fn () => $this->user->notify(new InAppNotification('Import finished', '120 rows', '/t/shell/dashboard')));
    resolve(CurrentTenant::class)->runAs($other, fn () => $this->user->notify(new InAppNotification('Other workspace')));

    $this->actingAs($this->user)->get('/t/shell/dashboard')->assertInertia(fn (Assert $page): Assert => $page->where('notifications_unread', 1));

    $response = $this->getJson('/t/shell/notifications')->assertOk()->assertJsonPath('unread', 1)->assertJsonCount(1, 'items');
    $id = $response->json('items.0.id');
    expect($response->json('items.0.title'))->toBe('Import finished');

    $this->postJson("/t/shell/notifications/{$id}/read")->assertOk();
    $this->getJson('/t/shell/notifications')->assertJsonPath('unread', 0);

    resolve(CurrentTenant::class)->runAs($this->tenant, fn () => $this->user->notify(new InAppNotification('Second')));
    $this->postJson('/t/shell/notifications/read-all')->assertOk();
    expect($this->user->unreadNotifications()->where('tenant_id', $this->tenant->id)->count())->toBe(0)
        ->and($this->user->unreadNotifications()->where('tenant_id', $other->id)->count())->toBe(1);
});

it('switches the interface language for the user', function (): void {
    $this->actingAs($this->user)->put('/preferences/locale', ['locale' => 'sw'])->assertRedirect();
    expect($this->user->fresh()?->locale)->toBe('sw');

    $this->get('/t/shell/dashboard')->assertInertia(fn (Assert $page): Assert => $page
        ->where('locale', 'sw')
        ->where('translations.Dashboard', 'Dashibodi'));

    $this->put('/preferences/locale', ['locale' => 'fr'])->assertSessionHasErrors('locale');
});

it('selects the active branch within the member\'s allowed branches', function (): void {
    [$a, $b] = resolve(CurrentTenant::class)->runAs($this->tenant, fn (): array => [Branch::factory()->default()->create(), Branch::factory()->create()]);
    $restricted = User::factory()->create();
    Membership::factory()->for($restricted)->for($this->tenant)->restrictedTo([$a->id])->create();

    $this->actingAs($this->user)->put('/t/shell/preferences/branch', ['branch_id' => $b->id])->assertRedirect();
    $this->get('/t/shell/dashboard')->assertInertia(fn (Assert $page): Assert => $page
        ->where('branch_switcher.current', $b->id)
        ->has('branch_switcher.options', 2));

    $this->actingAs($restricted)->put('/t/shell/preferences/branch', ['branch_id' => $b->id])->assertForbidden();
    $this->get('/t/shell/dashboard')->assertInertia(fn (Assert $page): Assert => $page->has('branch_switcher.options', 1));
});

it('searches the workspace within the user\'s permissions', function (): void {
    resolve(CurrentTenant::class)->runAs($this->tenant, function (): void {
        $role = Role::factory()->create(['name' => 'Search Admin']);
        $role->givePermissionTo(['roles.manage', 'settings.manage']);
        $this->user->assignRole($role);
        Branch::factory()->create(['name' => 'Searchable Westlands', 'code' => 'SWL']);
    });

    $this->actingAs($this->user)->getJson('/t/shell/search?q=sea')
        ->assertOk()
        ->assertJsonPath('sections.0.key', 'roles')
        ->assertJsonPath('sections.1.items.0.title', 'Searchable Westlands');

    $this->getJson('/t/shell/search?q=s')->assertExactJson(['sections' => []]);

    $plain = User::factory()->memberOf($this->tenant)->create();
    $this->actingAs($plain)->getJson('/t/shell/search?q=sea')->assertExactJson(['sections' => []]);
});
