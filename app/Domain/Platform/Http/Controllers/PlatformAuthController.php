<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Identity\Contracts\SecuritySettings;
use App\Domain\Platform\Models\PlatformUser;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

/** Platform operator sign-in with optional TOTP second factor (guard `platform`). */
final class PlatformAuthController extends Controller
{
    private const string PENDING = 'platform.login.id';

    public function create(): Response
    {
        return Inertia::render('platform/auth/login');
    }

    public function store(Request $request, SecuritySettings $security): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $key = 'platform-login|'.Str::lower($data['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, $security->loginMaxAttempts())) {
            throw ValidationException::withMessages(['email' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        $operator = PlatformUser::query()->where('email', Str::lower($data['email']))->first();

        if ($operator === null || ! $operator->isActive() || ! Hash::check($data['password'], $operator->password)) {
            RateLimiter::hit($key, $security->loginDecaySeconds());

            throw ValidationException::withMessages(['email' => __('These credentials do not match our records.')]);
        }

        RateLimiter::clear($key);

        if ($operator->two_factor_confirmed_at !== null) {
            $request->session()->put(self::PENDING, $operator->getKey());

            return to_route('platform.two-factor');
        }

        return $this->complete($request, $operator);
    }

    public function challenge(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->has(self::PENDING)) {
            return to_route('platform.login');
        }

        return Inertia::render('platform/auth/two-factor');
    }

    public function verify(Request $request, TwoFactorAuthenticationProvider $provider, SecuritySettings $security): RedirectResponse
    {
        $data = $request->validate(['code' => ['nullable', 'string'], 'recovery_code' => ['nullable', 'string']]);
        $pendingId = $request->session()->get(self::PENDING);
        $operator = is_string($pendingId) ? PlatformUser::query()->whereKey($pendingId)->first() : null;

        if ($operator === null || $operator->two_factor_secret === null) {
            return to_route('platform.login');
        }

        $key = 'platform-2fa|'.$operator->getKey();

        if (RateLimiter::tooManyAttempts($key, $security->loginMaxAttempts())) {
            throw ValidationException::withMessages(['code' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        $valid = false;

        if (is_string($data['code'] ?? null) && $data['code'] !== '') {
            $valid = $provider->verify((string) decrypt($operator->two_factor_secret), $data['code']);
        } elseif (is_string($data['recovery_code'] ?? null) && $data['recovery_code'] !== '') {
            $code = collect($operator->recoveryCodes())->first(fn (string $c): bool => hash_equals($c, (string) $data['recovery_code']));

            if ($code !== null) {
                $operator->replaceRecoveryCode($code);
                $valid = true;
            }
        }

        if (! $valid) {
            RateLimiter::hit($key, $security->loginDecaySeconds());

            throw ValidationException::withMessages(['code' => __('The provided two factor authentication code was invalid.')]);
        }

        RateLimiter::clear($key);
        $request->session()->forget(self::PENDING);

        return $this->complete($request, $operator);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('platform')->logout();
        $request->session()->regenerateToken();

        return to_route('platform.login');
    }

    private function complete(Request $request, PlatformUser $operator): RedirectResponse
    {
        Auth::guard('platform')->login($operator);
        $request->session()->regenerate();
        $operator->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();

        return redirect()->intended(route('platform.tenants.index'));
    }
}
