<?php

declare(strict_types=1);

use App\Domain\Identity\Models\TrustedDevice;
use App\Domain\Identity\Support\TrustedDevices;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Database\Seeders\Core\CoreSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    config(['queue.default' => 'sync']);
    $this->tenant = Tenant::factory()->create();
    resolve(CurrentTenant::class)->runAs($this->tenant, fn () => ChannelProvider::factory()->create());
    $this->lastCode = function (): string {
        $body = Message::acrossTenants()->where('source_type', 'sign_in_code')->latest('id')->value('body_rendered');
        preg_match('/\d{6}/', (string) $body, $m);

        return $m[0];
    };
});

it('asks for the SMS code after the password and remembers the browser', function (): void {
    $user = User::factory()->memberOf($this->tenant)->create(['phone' => '+254711000001']);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/workspaces');
    $this->get('/workspaces')->assertRedirect('/sign-in/code');
    $this->get('/sign-in/code')->assertInertia(fn (Assert $p): Assert => $p->component('auth/sms-code')->where('needs_phone', false));
    expect(Message::acrossTenants()->where('source_type', 'sign_in_code')->value('to_address'))->toBe('+254711000001');

    $this->post('/sign-in/code', ['code' => '000000'])->assertSessionHasErrors('code');
    $response = $this->post('/sign-in/code', ['code' => ($this->lastCode)(), 'trust' => '1'])->assertRedirect('/workspaces');
    $token = $response->getCookie(TrustedDevices::COOKIE)?->getValue();
    expect($token)->toBeString()->and(TrustedDevice::query()->where('token_hash', hash('sha256', (string) $token))->exists())->toBeTrue();
    expect($this->get('/workspaces')->headers->get('Location'))->not->toContain('sign-in');

    // Same browser next time: no code.
    $this->post('/logout');
    $this->withCookie(TrustedDevices::COOKIE, (string) $token)->post('/login', ['email' => $user->email, 'password' => 'password']);
    expect($this->get('/workspaces')->headers->get('Location'))->not->toContain('sign-in');

    // A forged token, another browser, or a changed password: code again.
    $again = function (string $cookie, string $agent = 'Symfony') use ($user): void {
        $this->post('/logout');
        $this->withCookie(TrustedDevices::COOKIE, $cookie)->withHeader('User-Agent', $agent)
            ->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/workspaces')->assertRedirect('/sign-in/code');
    };
    $again('forged-token');
    $again((string) $token, 'Other browser');
    $user->update(['password' => 'Another-password-2026']);
    $this->post('/logout');
    $this->withCookie(TrustedDevices::COOKIE, (string) $token)->post('/login', ['email' => $user->email, 'password' => 'Another-password-2026']);
    $this->get('/workspaces')->assertRedirect('/sign-in/code');
});

it('does not trust the browser unless asked, and lets the user remove trusted browsers', function (): void {
    $user = User::factory()->memberOf($this->tenant)->create(['phone' => '+254711000001']);
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/sign-in/code', ['code' => ($this->lastCode)()])->assertCookieMissing(TrustedDevices::COOKIE);
    expect(TrustedDevice::query()->count())->toBe(0);

    $device = TrustedDevice::query()->create(['user_id' => $user->id, 'token_hash' => hash('sha256', 'x'), 'user_agent_hash' => hash('sha256', 'Symfony'), 'label' => 'Chrome', 'expires_at' => now()->addDay()]);
    $other = User::factory()->create();
    $this->actingAs($other)->delete("/settings/trusted-devices/{$device->id}")->assertNotFound();
    $this->actingAs($user)->delete("/settings/trusted-devices/{$device->id}")->assertRedirect();
    expect($device->fresh()->revoked_at)->not->toBeNull();
});

it('makes a user without a phone add one, then saves it once the code is confirmed', function (): void {
    $user = User::factory()->memberOf($this->tenant)->create(['phone' => null]);
    $taken = User::factory()->create(['phone' => '+254722000002']);

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->get('/sign-in/code')->assertInertia(fn (Assert $p): Assert => $p->where('needs_phone', true));
    $this->post('/sign-in/code/phone', ['phone' => $taken->phone])->assertSessionHasErrors('phone');
    $this->post('/sign-in/code/phone', ['phone' => '0733 000 003'])->assertRedirect('/sign-in/code');
    expect($user->fresh()->phone)->toBeNull();

    $this->post('/sign-in/code', ['code' => ($this->lastCode)()])->assertRedirect('/workspaces');
    expect($user->fresh()->phone)->toBe('+254733000003');
});

it('skips the code when the workspace has it off or no SMS provider', function (): void {
    $user = User::factory()->memberOf($this->tenant)->create(['phone' => '+254711000001']);
    resolve(CurrentTenant::class)->runAs($this->tenant, fn () => ChannelProvider::query()->update(['is_active' => false]));

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    expect($this->get('/workspaces')->headers->get('Location'))->not->toContain('sign-in');
});
