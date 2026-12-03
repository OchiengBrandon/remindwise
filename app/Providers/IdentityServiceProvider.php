<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Identity\Contracts\SecuritySettings;
use App\Domain\Identity\Listeners\RequireSmsSignInCode;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Permissions\CorePermissions;
use App\Domain\Identity\Permissions\PermissionRegistry;
use App\Domain\Identity\Policies\RolePolicy;
use App\Domain\Identity\Support\ConfigSecuritySettings;
use App\Domain\Identity\Support\CurrentMembership;
use App\Domain\Identity\Support\PasswordPolicy;
use App\Domain\Identity\Support\TrustedDevices;
use App\Domain\Platform\Support\ImpersonationSession;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Fortify;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CurrentMembership::class);
        $this->app->scoped(ImpersonationSession::class);
        $this->app->singletonIf(SecuritySettings::class, ConfigSecuritySettings::class);
        $this->app->singleton(PermissionRegistry::class, static function (): PermissionRegistry {
            $registry = new PermissionRegistry;
            CorePermissions::register($registry);

            return $registry;
        });
    }

    public function boot(): void
    {
        Gate::policy(Role::class, RolePolicy::class);

        Password::defaults(fn (): Password => $this->app->make(PasswordPolicy::class)->rule());

        // Spatie teams mode: the permission team follows the active tenant.
        $this->app->make(CurrentTenant::class)->onChange(function (?Tenant $tenant): void {
            setPermissionsTeamId($tenant?->getKey());
            $this->app->make(CurrentMembership::class)->set(null);
        });

        // Workspace owners can do everything inside their tenant.
        Gate::before(function (mixed $user): ?bool {
            if (! $user instanceof User) {
                return null;
            }

            $membership = $this->app->make(CurrentMembership::class)->get();

            return $membership !== null && $membership->is_owner && $membership->user_id === $user->getKey() ? true : null;
        });

        // Disabled users cannot sign in, even with the right password.
        Fortify::authenticateUsing(static function (Request $request): ?User {
            $user = User::query()->where('email', $request->string(Fortify::username())->lower()->toString())->first();

            if ($user === null || ! $user->isActive() || ! Hash::check($request->string('password')->toString(), $user->password)) {
                return null;
            }

            return $user;
        });

        Event::listen(Login::class, RequireSmsSignInCode::class);

        // A new password ends every browser's trust: the SMS code is asked again everywhere.
        User::updated(function (User $user): void {
            if ($user->wasChanged('password')) {
                $this->app->make(TrustedDevices::class)->revoke($user);
            }
        });

        Event::listen(function (Login $event): void {
            // An operator signing in as the user is not the user's own sign-in.
            if ($event->user instanceof User && ! $this->app->make(ImpersonationSession::class)->active()) {
                $event->user->forceFill([
                    'last_login_at' => now(),
                    'last_login_ip' => request()->ip(),
                ])->saveQuietly();
            }
        });
    }
}
