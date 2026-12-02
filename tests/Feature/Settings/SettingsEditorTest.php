<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Role;
use App\Domain\Platform\Enums\PlatformRole;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Facades\Settings;
use Database\Seeders\Core\CoreSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    $this->tenant = Tenant::factory()->create(['slug' => 'se']);
    $this->admin = User::factory()->memberOf($this->tenant)->create();
    resolve(CurrentTenant::class)->runAs($this->tenant, function (): void {
        $role = Role::factory()->create();
        $role->givePermissionTo('settings.manage');
        $this->admin->assignRole($role);
    });
});

it('lists tenant-scope settings with sources and saves atomically', function (): void {
    $this->actingAs($this->admin)->get('/t/se/settings')->assertInertia(fn (Assert $p): Assert => $p
        ->component('workspace-settings/index')->where('scope', 'tenant')
        ->where('rows', fn ($rows): bool => collect($rows)->contains(fn ($r): bool => $r['key'] === 'sms.max_segments' && $r['source'] === 'default')));

    $this->put('/t/se/settings', ['scope' => 'tenant', 'values' => ['sms.max_segments' => 99, 'sms.allow_unicode' => false], 'reset' => []])
        ->assertSessionHasErrors('values.sms.max_segments');
    expect(Settings::for($this->tenant)->get('sms.allow_unicode')->bool())->toBeTrue();

    $this->put('/t/se/settings', ['scope' => 'tenant', 'values' => ['sms.max_segments' => 4], 'reset' => []])->assertRedirect();
    expect(Settings::for($this->tenant)->get('sms.max_segments')->int())->toBe(4);

    $this->put('/t/se/settings', ['scope' => 'tenant', 'values' => [], 'reset' => ['sms.max_segments']])->assertRedirect();
    expect(Settings::for($this->tenant)->get('sms.max_segments')->int())->toBe(3);
});

it('lets any member edit personal settings but not workspace ones', function (): void {
    $member = User::factory()->memberOf($this->tenant)->create();
    $this->actingAs($member)->get('/t/se/settings?scope=tenant')->assertForbidden();
    $this->actingAs($member)->get('/t/se/settings')->assertOk();
    $this->actingAs($member)->put('/t/se/settings', ['scope' => 'user', 'values' => ['localisation.locale' => 'sw'], 'reset' => []])->assertRedirect();
    expect(Settings::for($this->tenant, null, $member)->get('localisation.locale')->string())->toBe('sw');
    $this->actingAs($member)->put('/t/se/settings', ['scope' => 'user', 'values' => ['sms.max_segments' => 2], 'reset' => []])->assertSessionHasErrors('values.sms.max_segments');
});

it('never sends secrets to the page', function (): void {
    $op = PlatformUser::factory()->role(PlatformRole::Owner)->create();
    $this->actingAs($op, 'platform')->put('/platform/settings', ['values' => ['ops.health_token' => 'super-secret-token-123'], 'reset' => []])->assertRedirect();
    $this->actingAs($op, 'platform')->get('/platform/settings')->assertDontSee('super-secret-token-123');
});
