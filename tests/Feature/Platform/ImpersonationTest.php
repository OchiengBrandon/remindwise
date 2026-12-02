<?php

declare(strict_types=1);

use App\Domain\Platform\Enums\PlatformRole;
use App\Domain\Platform\Models\Impersonation;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'imp']);
    $this->member = User::factory()->memberOf($this->tenant)->create(['name' => 'Jane Member']);
    $this->operator = PlatformUser::factory()->role(PlatformRole::Support)->create(['name' => 'Sam Support']);
});

it('lists impersonable members', function (): void {
    User::factory()->disabled()->memberOf($this->tenant)->create();

    $this->actingAs($this->operator, 'platform')
        ->getJson("/platform/tenants/{$this->tenant->id}/members")
        ->assertOk()
        ->assertJsonCount(1, 'members')
        ->assertJsonPath('members.0.name', 'Jane Member');
});

it('starts a time-boxed, audited impersonation with a banner and tags requests', function (): void {
    Route::middleware(['web', 'auth:web', 'tenant', 'tenant.member'])->get('t/{tenant}/ctx', fn (): array => ['by' => Context::get('impersonated_by')]);

    $this->actingAs($this->operator, 'platform')
        ->post("/platform/tenants/{$this->tenant->id}/impersonate", ['user_id' => $this->member->id, 'reason' => 'Customer asked for help with SMS', 'minutes' => 15])
        ->assertRedirect('/t/imp/dashboard');

    $impersonation = Impersonation::query()->firstOrFail();
    expect($impersonation->reason)->toBe('Customer asked for help with SMS')
        ->and($impersonation->expires_at->diffInMinutes($impersonation->started_at, true))->toEqual(15.0);
    $this->assertAuthenticatedAs($this->member, 'web');
    expect($this->member->fresh()?->last_login_at)->toBeNull();

    $this->get('/t/imp/dashboard')->assertInertia(fn (Assert $page): Assert => $page
        ->where('impersonation.operator', 'Sam Support')
        ->where('impersonation.user', 'Jane Member'));
    $this->getJson('/t/imp/ctx')->assertExactJson(['by' => $this->operator->id]);

    $this->post('/platform/impersonation/stop')->assertRedirect('/platform/tenants');
    $this->assertGuest('web');
    expect($impersonation->fresh()?->ended_reason)->toBe(Impersonation::ENDED_STOPPED);
});

it('ends expired impersonations automatically', function (): void {
    $this->actingAs($this->operator, 'platform')
        ->post("/platform/tenants/{$this->tenant->id}/impersonate", ['user_id' => $this->member->id, 'reason' => 'Investigating a report', 'minutes' => 5]);

    $this->travel(6)->minutes();

    $this->get('/t/imp/dashboard')->assertRedirect('/platform/tenants');
    $this->assertGuest('web');
    expect(Impersonation::query()->firstOrFail()->ended_reason)->toBe(Impersonation::ENDED_EXPIRED);
});

it('validates reason, duration, membership and ability', function (): void {
    $outsider = User::factory()->create();

    $this->actingAs($this->operator, 'platform')
        ->post("/platform/tenants/{$this->tenant->id}/impersonate", ['user_id' => $this->member->id, 'reason' => 'short', 'minutes' => 600])
        ->assertSessionHasErrors(['reason', 'minutes']);
    $this->post("/platform/tenants/{$this->tenant->id}/impersonate", ['user_id' => $outsider->id, 'reason' => 'Valid reason here', 'minutes' => 10])
        ->assertSessionHasErrors('user_id');

    $this->actingAs(PlatformUser::factory()->role(PlatformRole::Billing)->create(), 'platform')
        ->post("/platform/tenants/{$this->tenant->id}/impersonate", ['user_id' => $this->member->id, 'reason' => 'Valid reason here', 'minutes' => 10])
        ->assertForbidden();

    expect(Impersonation::query()->count())->toBe(0);
});
