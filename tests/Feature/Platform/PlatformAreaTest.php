<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Notifications\UserInvited;
use App\Domain\Platform\Enums\PlatformRole;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

it('keeps platform and tenant guards separate', function (): void {
    $operator = PlatformUser::factory()->create();
    $tenantUser = User::factory()->create();

    $this->get('/platform/tenants')->assertRedirect('/platform/login');
    $this->actingAs($tenantUser)->get('/platform/tenants')->assertRedirect('/platform/login');
    $this->actingAs($operator, 'platform')->get('/platform/tenants')->assertOk();
});

it('signs operators in with password and TOTP', function (): void {
    $operator = PlatformUser::factory()->create(['email' => 'ops@example.com']);
    $operator->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => encrypt(json_encode(['rc-one-1234']))])->save();

    $this->post('/platform/login', ['email' => 'ops@example.com', 'password' => 'password'])->assertRedirect('/platform/two-factor');
    $this->assertGuest('platform');

    $this->post('/platform/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');

    $provider = Mockery::mock(TwoFactorAuthenticationProvider::class);
    $provider->shouldReceive('verify')->andReturn(true);
    app()->instance(TwoFactorAuthenticationProvider::class, $provider);

    $this->post('/platform/two-factor', ['code' => '123456'])->assertRedirect('/platform/tenants');
    $this->assertAuthenticatedAs($operator, 'platform');
    expect($operator->fresh()?->last_login_at)->not->toBeNull();
});

it('accepts recovery codes once and rejects bad passwords and disabled operators', function (): void {
    $operator = PlatformUser::factory()->create(['email' => 'rc@example.com']);
    $operator->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => encrypt(json_encode(['rc-one-1234']))])->save();
    PlatformUser::factory()->disabled()->create(['email' => 'off@example.com']);

    $this->post('/platform/login', ['email' => 'rc@example.com', 'password' => 'nope'])->assertSessionHasErrors('email');
    $this->post('/platform/login', ['email' => 'off@example.com', 'password' => 'password'])->assertSessionHasErrors('email');

    $this->post('/platform/login', ['email' => 'rc@example.com', 'password' => 'password']);
    $this->post('/platform/two-factor', ['recovery_code' => 'rc-one-1234'])->assertRedirect('/platform/tenants');
    expect($operator->fresh()?->recoveryCodes())->not->toContain('rc-one-1234');
});

it('creates a tenant in onboarding and invites its owner', function (): void {
    Notification::fake();
    $operator = PlatformUser::factory()->create(['name' => 'Ops Lead']);
    $plan = Plan::factory()->create();

    $this->actingAs($operator, 'platform')->post('/platform/tenants', [
        'name' => 'Eldoret Eye Centre', 'slug' => '', 'business_type_key' => 'eye_clinic',
        'timezone' => 'Africa/Nairobi', 'plan_id' => $plan->id, 'trial_days' => 14, 'owner_email' => 'owner@eldoreteye.co.ke',
    ])->assertRedirect('/platform/tenants');

    $tenant = Tenant::query()->where('slug', 'eldoret-eye-centre')->firstOrFail();
    $invitation = Invitation::acrossTenants()->where('tenant_id', $tenant->id)->firstOrFail();

    expect($tenant->status)->toBe(TenantStatus::Onboarding)
        ->and($tenant->plan_id)->toBe($plan->id)
        ->and($tenant->trial_ends_at)->not->toBeNull()
        ->and($invitation->is_owner)->toBeTrue()
        ->and($invitation->email)->toBe('owner@eldoreteye.co.ke');
    Notification::assertSentOnDemand(UserInvited::class, fn (UserInvited $n): bool => $n->inviterName === 'Ops Lead');
});

it('validates tenant creation', function (): void {
    Tenant::factory()->create(['slug' => 'taken']);

    $this->actingAs(PlatformUser::factory()->create(), 'platform')->post('/platform/tenants', [
        'name' => 'X', 'slug' => 'taken', 'business_type_key' => 'Bad Key', 'timezone' => 'Nowhere', 'owner_email' => 'bad',
    ])->assertSessionHasErrors(['slug', 'business_type_key', 'timezone', 'owner_email']);

    $this->post('/platform/tenants', ['name' => 'Www', 'slug' => 'www', 'business_type_key' => 'generic', 'timezone' => 'UTC', 'owner_email' => 'a@b.co'])
        ->assertSessionHasErrors('slug');
});

it('suspends with a reason, reactivates, closes and changes plans', function (): void {
    $tenant = Tenant::factory()->create();
    $plan = Plan::factory()->create();
    $this->actingAs(PlatformUser::factory()->create(), 'platform');

    $this->put("/platform/tenants/{$tenant->id}/status", ['status' => 'suspended'])->assertSessionHasErrors('reason');
    $this->put("/platform/tenants/{$tenant->id}/status", ['status' => 'suspended', 'reason' => 'Unpaid'])->assertSessionHasNoErrors();
    expect($tenant->fresh()?->status)->toBe(TenantStatus::Suspended)->and($tenant->fresh()?->suspension_reason)->toBe('Unpaid');

    $this->put("/platform/tenants/{$tenant->id}/status", ['status' => 'active'])->assertSessionHasNoErrors();
    $this->put("/platform/tenants/{$tenant->id}/status", ['status' => 'closed'])->assertSessionHasNoErrors();
    $this->put("/platform/tenants/{$tenant->id}/status", ['status' => 'active'])->assertSessionHasErrors('status');

    $this->put("/platform/tenants/{$tenant->id}/plan", ['plan_id' => $plan->id])->assertSessionHasNoErrors();
    expect($tenant->fresh()?->plan_id)->toBe($plan->id);
});

it('lists tenants with usage, search and status filter', function (): void {
    Tenant::factory()->create(['name' => 'Kisumu Optics', 'slug' => 'kisumu-optics']);
    Tenant::factory()->suspended()->create(['name' => 'Nakuru Salon', 'slug' => 'nakuru-salon']);
    User::factory()->memberOf(Tenant::query()->where('slug', 'kisumu-optics')->first())->create();

    $this->actingAs(PlatformUser::factory()->role(PlatformRole::Readonly)->create(), 'platform')
        ->get('/platform/tenants?search=kisumu')
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('platform/tenants/index')
            ->has('tenants.data', 1)
            ->where('tenants.data.0.members_count', 1)
            ->where('operator.role', 'readonly'));

    $this->get('/platform/tenants?status=suspended')->assertInertia(fn (Assert $page): Assert => $page->has('tenants.data', 1));
});

it('enforces platform roles', function (): void {
    $tenant = Tenant::factory()->create();

    $this->actingAs(PlatformUser::factory()->role(PlatformRole::Readonly)->create(), 'platform');
    $this->put("/platform/tenants/{$tenant->id}/status", ['status' => 'suspended', 'reason' => 'x'])->assertForbidden();
    $this->get('/platform/plans')->assertForbidden();
    $this->get('/platform/operators')->assertForbidden();

    $this->actingAs(PlatformUser::factory()->role(PlatformRole::Billing)->create(), 'platform');
    $this->get('/platform/plans')->assertOk();
    $this->post('/platform/tenants', [])->assertForbidden();
});

it('manages plans and refuses deleting plans in use', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform');
    $payload = [
        'key' => 'clinic', 'name' => ['en' => 'Clinic', 'sw' => 'Kliniki'], 'description' => ['en' => 'For clinics'],
        'limits' => ['users' => 10, 'branches' => 3, 'patients' => 5000, 'monthly_sms_included' => 1000, 'email_included' => 5000, 'workflows' => 25, 'api_access' => true, 'integrations' => ['mpesa']],
        'price_minor' => 650000, 'currency' => 'KES', 'billing_period' => 'monthly', 'is_public' => true, 'is_active' => true, 'sort_order' => 1,
    ];

    $this->post('/platform/plans', $payload)->assertRedirect('/platform/plans');
    $plan = Plan::query()->where('key', 'clinic')->firstOrFail();
    expect($plan->price?->amountMinor)->toBe(650000)->and($plan->limit('workflows'))->toBe(25);

    $this->put("/platform/plans/{$plan->id}", [...$payload, 'price_minor' => 700000])->assertSessionHasNoErrors();
    Tenant::factory()->create(['plan_id' => $plan->id]);
    $this->delete("/platform/plans/{$plan->id}")->assertSessionHasErrors('plan');

    $this->post('/platform/plans', [...$payload, 'billing_period' => 'weekly', 'limits' => []])->assertSessionHasErrors(['key', 'billing_period', 'limits']);
});

it('manages platform users and protects the last owner', function (): void {
    $me = PlatformUser::factory()->create();
    $this->actingAs($me, 'platform');

    $this->post('/platform/operators', ['name' => 'Support Agent', 'email' => 'Support@Example.com', 'role' => 'support', 'password' => 'Str0ng-Passw0rd', 'password_confirmation' => 'Str0ng-Passw0rd'])
        ->assertSessionHasNoErrors();
    $agent = PlatformUser::query()->where('email', 'support@example.com')->firstOrFail();

    $this->put("/platform/operators/{$agent->id}", ['role' => 'billing', 'status' => 'disabled'])->assertSessionHasNoErrors();
    $this->put("/platform/operators/{$me->id}", ['role' => 'support', 'status' => 'active'])->assertSessionHasErrors('role');

    $other = PlatformUser::factory()->create();
    $this->actingAs($other, 'platform')->put("/platform/operators/{$me->id}", ['role' => 'readonly', 'status' => 'active'])->assertSessionHasNoErrors();
    $this->actingAs($me->fresh() ?? $me, 'platform')->get('/platform/operators')->assertForbidden();
});

it('lets operators enable and confirm two-factor on their profile', function (): void {
    $operator = PlatformUser::factory()->create();
    $this->actingAs($operator, 'platform')->post('/platform/profile/two-factor')->assertRedirect();

    $this->get('/platform/profile')->assertInertia(fn (Assert $page): Assert => $page
        ->component('platform/profile')
        ->where('two_factor.pending', true)
        ->whereType('two_factor.qr_svg', 'string'));

    $provider = Mockery::mock(TwoFactorAuthenticationProvider::class);
    $provider->shouldReceive('verify')->andReturn(true);
    app()->instance(TwoFactorAuthenticationProvider::class, $provider);

    $this->post('/platform/profile/two-factor/confirm', ['code' => '123456'])->assertSessionHasNoErrors();
    expect($operator->fresh()?->two_factor_confirmed_at)->not->toBeNull();
});
