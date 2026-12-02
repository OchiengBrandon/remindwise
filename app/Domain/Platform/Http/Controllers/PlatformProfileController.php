<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Models\PlatformUser;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;

/** Platform operator profile: password and two-factor authentication. */
final class PlatformProfileController extends Controller
{
    public function edit(): Response
    {
        $operator = $this->operator();
        $pending = $operator->two_factor_secret !== null && $operator->two_factor_confirmed_at === null;

        return Inertia::render('platform/profile', [
            'two_factor' => [
                'enabled' => $operator->two_factor_confirmed_at !== null,
                'pending' => $pending,
                'qr_svg' => $pending ? $operator->twoFactorQrCodeSvg() : null,
                'secret' => $pending ? decrypt((string) $operator->two_factor_secret) : null,
                'recovery_codes' => $operator->two_factor_confirmed_at !== null ? $operator->recoveryCodes() : [],
            ],
        ]);
    }

    public function password(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password:platform'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $this->operator()->update(['password' => $request->string('password')->toString()]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return back();
    }

    public function enableTwoFactor(EnableTwoFactorAuthentication $enable): RedirectResponse
    {
        $enable($this->operator());

        return back();
    }

    public function confirmTwoFactor(Request $request, ConfirmTwoFactorAuthentication $confirm): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);
        $confirm($this->operator(), $request->string('code')->toString());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Two-factor authentication enabled.')]);

        return back();
    }

    public function disableTwoFactor(Request $request, DisableTwoFactorAuthentication $disable): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password:platform']]);
        $disable($this->operator());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Two-factor authentication disabled.')]);

        return back();
    }

    public function recoveryCodes(GenerateNewRecoveryCodes $generate): RedirectResponse
    {
        $generate($this->operator());

        return back();
    }

    private function operator(): PlatformUser
    {
        $operator = Auth::guard('platform')->user();
        abort_unless($operator instanceof PlatformUser, 401);

        return $operator;
    }
}
