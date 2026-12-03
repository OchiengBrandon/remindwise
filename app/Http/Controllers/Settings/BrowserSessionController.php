<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Support\BrowserSessions;
use App\Domain\Identity\Support\TrustedDevices;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\LogoutOtherSessionsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/** "Log out other devices" and per-session revoke (spec 01 §5). */
final class BrowserSessionController extends Controller
{
    public function destroy(Request $request, string $session, BrowserSessions $sessions): RedirectResponse
    {
        abort_if($session === $request->session()->getId(), 422, __('Use “Log out” to end the current session.'));
        abort_unless($sessions->revoke($this->authUser($request), $session), 404);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Session ended.')]);

        return back();
    }

    public function destroyOthers(LogoutOtherSessionsRequest $request, BrowserSessions $sessions, TrustedDevices $devices): RedirectResponse
    {
        $user = $this->authUser($request);

        Auth::logoutOtherDevices($request->string('password')->toString());
        $count = $sessions->revokeOthers($user, $request->session()->getId());
        $devices->revoke($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('{0} No other sessions were active.|{1} Logged out of :count other session.|[2,*] Logged out of :count other sessions.', $count, ['count' => $count])]);

        return back();
    }

    public function forgetDevice(Request $request, string $device, TrustedDevices $devices): RedirectResponse
    {
        abort_unless($devices->revoke($this->authUser($request), $device) > 0, 404);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('This browser will be asked for a code again.')]);

        return back();
    }

    public function forgetAllDevices(Request $request, TrustedDevices $devices): RedirectResponse
    {
        $devices->revoke($this->authUser($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('All browsers will be asked for a code again.')]);

        return back();
    }
}
