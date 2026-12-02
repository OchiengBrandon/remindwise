<?php

declare(strict_types=1);

namespace App\Domain\Audit\Listeners;

use App\Domain\Audit\Support\Audit;
use App\Domain\Platform\Support\ImpersonationSession;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

/** Sign-in, sign-out, failed attempts, password resets and 2FA changes (spec 01 §7). */
final class AuditAuthenticationEvents
{
    public function login(Login $event): void
    {
        if (resolve(ImpersonationSession::class)->active()) {
            return;
        }

        Audit::record('login', 'Signed in', $this->model($event->user), $event->user, extra: ['guard' => $event->guard]);
    }

    public function failed(Failed $event): void
    {
        $email = $event->credentials['email'] ?? null;

        Audit::record('login_failed', 'Failed sign-in attempt', $this->model($event->user), extra: [
            'guard' => $event->guard,
            // Never store full credentials; a masked hint helps spot credential stuffing.
            'email' => is_string($email) ? Str::mask($email, '*', 2, max(0, strpos($email, '@') - 2)) : null,
        ]);
    }

    public function logout(Logout $event): void
    {
        if ($event->user !== null) {
            Audit::record('logout', 'Signed out', $this->model($event->user), $event->user, extra: ['guard' => $event->guard]);
        }
    }

    public function passwordReset(PasswordReset $event): void
    {
        Audit::record('password_reset', 'Password reset', $this->model($event->user), $event->user);
    }

    public function twoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        Audit::record('two_factor_enabled', 'Two-factor authentication enabled', $this->model($event->user), $event->user);
    }

    public function twoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        Audit::record('two_factor_disabled', 'Two-factor authentication disabled', $this->model($event->user), $event->user);
    }

    public function recoveryCodes(RecoveryCodesGenerated $event): void
    {
        Audit::record('two_factor_recovery_codes', 'Two-factor recovery codes regenerated', $this->model($event->user), $event->user);
    }

    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [
            Login::class => 'login',
            Failed::class => 'failed',
            Logout::class => 'logout',
            PasswordReset::class => 'passwordReset',
            TwoFactorAuthenticationConfirmed::class => 'twoFactorConfirmed',
            TwoFactorAuthenticationDisabled::class => 'twoFactorDisabled',
            RecoveryCodesGenerated::class => 'recoveryCodes',
        ];
    }

    private function model(mixed $user): ?Model
    {
        return $user instanceof Model && $user instanceof Authenticatable ? $user : null;
    }
}
