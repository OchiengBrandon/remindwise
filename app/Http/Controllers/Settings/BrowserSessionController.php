<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Support\BrowserSessions;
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

    public function destroyOthers(LogoutOtherSessionsRequest $request, BrowserSessions $sessions): RedirectResponse
    {
        $user = $this->authUser($request);

        Auth::logoutOtherDevices($request->string('password')->toString());
        $count = $sessions->revokeOthers($user, $request->session()->getId());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('{0} No other sessions were active.|{1} Logged out of :count other session.|[2,*] Logged out of :count other sessions.', $count, ['count' => $count])]);

        return back();
    }
}
