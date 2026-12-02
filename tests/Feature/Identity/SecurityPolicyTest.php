<?php

declare(strict_types=1);

use App\Domain\Identity\Contracts\SecuritySettings;
use App\Domain\Identity\Support\BrowserSessions;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Inertia\Testing\AssertableInertia as Assert;

/** @param array<string, mixed> $overrides */
function fakeSecurity(array $overrides = []): void
{
    app()->instance(SecuritySettings::class, new readonly class($overrides) implements SecuritySettings
    {
        /** @param array<string, mixed> $o */
        public function __construct(private array $o) {}

        public function loginMaxAttempts(): int
        {
            return (int) ($this->o['attempts'] ?? 5);
        }

        public function loginDecaySeconds(): int
        {
            return (int) ($this->o['decay'] ?? 60);
        }

        public function passwordPolicy(): array
        {
            return ($this->o['password'] ?? []) + ['min_length' => 8, 'require_mixed' => false, 'require_numbers' => false, 'require_symbols' => false, 'uncompromised' => false];
        }

        public function sessionLifetimeMinutes(): int
        {
            return (int) ($this->o['lifetime'] ?? 120);
        }

        public function invitationTtlHours(): int
        {
            return 168;
        }

        public function requireTwoFactorRoles(): array
        {
            return [];
        }
    });
}

it('builds the password rule from the security settings', function (): void {
    fakeSecurity(['password' => ['min_length' => 12, 'require_numbers' => true, 'require_symbols' => true]]);

    $passes = fn (string $value): bool => Validator::make(['p' => $value], ['p' => [Password::defaults()]])->passes();

    expect($passes('short1!'))->toBeFalse()
        ->and($passes('longenoughpassword'))->toBeFalse()
        ->and($passes('longenough123'))->toBeFalse()
        ->and($passes('longenough12!'))->toBeTrue();
});

it('throttles logins with the configured attempts', function (): void {
    fakeSecurity(['attempts' => 2, 'decay' => 300]);
    $user = User::factory()->create();

    foreach (range(1, 2) as $attempt) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertTooManyRequests();
    $this->assertGuest();
});

it('applies the session lifetime setting to web requests', function (): void {
    fakeSecurity(['lifetime' => 30]);

    $this->get('/login')->assertOk();

    expect(config('session.lifetime'))->toBe(30);
});

it('lists, revokes and logs out other sessions', function (): void {
    $user = User::factory()->create(['password' => Hash::make('secret-pass-1')]);
    $other = User::factory()->create();

    DB::table('sessions')->insert([
        ['id' => 'sess-phone', 'user_id' => $user->id, 'ip_address' => '41.90.1.2', 'user_agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile Safari/537.36', 'payload' => '', 'last_activity' => now()->subHour()->timestamp],
        ['id' => 'sess-laptop', 'user_id' => $user->id, 'ip_address' => '41.90.1.3', 'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) Firefox/131.0', 'payload' => '', 'last_activity' => now()->subMinutes(5)->timestamp],
        ['id' => 'sess-someone', 'user_id' => $other->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => now()->timestamp],
    ]);

    $listed = resolve(BrowserSessions::class)->for($user, 'sess-laptop');
    expect($listed)->toHaveCount(2)
        ->and($listed[0])->toMatchArray(['id' => 'sess-laptop', 'platform' => 'macOS', 'browser' => 'Firefox', 'is_current' => true, 'is_mobile' => false])
        ->and($listed[1])->toMatchArray(['platform' => 'Android', 'browser' => 'Chrome', 'is_mobile' => true]);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get('/settings/security')
        ->assertInertia(fn (Assert $page): Assert => $page->has('sessions', 2));

    $this->delete('/settings/sessions/sess-someone')->assertNotFound();
    $this->delete('/settings/sessions/sess-phone')->assertRedirect();
    expect(DB::table('sessions')->where('id', 'sess-phone')->exists())->toBeFalse();

    $this->delete('/settings/sessions', ['password' => 'wrong'])->assertSessionHasErrors('password');
    $this->delete('/settings/sessions', ['password' => 'secret-pass-1'])->assertSessionHasNoErrors();

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('id', 'sess-someone')->exists())->toBeTrue();
});
