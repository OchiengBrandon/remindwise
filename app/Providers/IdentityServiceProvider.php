<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Identity\Contracts\SecuritySettings;
use App\Domain\Identity\Support\ConfigSecuritySettings;
use App\Domain\Identity\Support\CurrentMembership;
use App\Domain\Identity\Support\PasswordPolicy;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Fortify;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CurrentMembership::class);
        $this->app->singletonIf(SecuritySettings::class, ConfigSecuritySettings::class);
    }

    public function boot(): void
    {
        Password::defaults(fn (): Password => $this->app->make(PasswordPolicy::class)->rule());

        // Disabled users cannot sign in, even with the right password.
        Fortify::authenticateUsing(static function (Request $request): ?User {
            $user = User::query()->where('email', $request->string(Fortify::username())->lower()->toString())->first();

            if ($user === null || ! $user->isActive() || ! Hash::check($request->string('password')->toString(), $user->password)) {
                return null;
            }

            return $user;
        });

        Event::listen(static function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill([
                    'last_login_at' => now(),
                    'last_login_ip' => request()->ip(),
                ])->saveQuietly();
            }
        });
    }
}
