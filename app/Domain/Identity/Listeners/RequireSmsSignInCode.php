<?php

declare(strict_types=1);

namespace App\Domain\Identity\Listeners;

use App\Domain\Identity\Support\SmsSignInCode;
use App\Domain\Identity\Support\TrustedDevices;
use App\Domain\Platform\Support\ImpersonationSession;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use App\Support\Facades\Settings;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/**
 * After the password, users of a workspace with SMS sign-in confirmation must enter a code sent to
 * their phone (or first add a phone). Authenticator-app 2FA, passkeys, impersonation and trusted
 * browsers skip this step.
 */
final readonly class RequireSmsSignInCode
{
    public function __construct(private SmsSignInCode $codes, private Request $request, private ImpersonationSession $impersonation, private TrustedDevices $devices) {}

    public function handle(Login $event): void
    {
        $user = $event->user;
        if ($event->guard !== 'web' || ! $user instanceof User || $user->two_factor_confirmed_at !== null
            || $this->impersonation->active() || $this->request->routeIs('passkey.*')) {
            return;
        }
        $tenant = $this->codes->tenantFor($user);
        if (! $tenant instanceof Tenant) {
            return;
        }
        // Trusted browsers only count while the workspace allows trust (default 0: code at every sign-in).
        if (Settings::for($tenant)->get('security.sms_code.trust_days')->int() > 0 && $this->devices->recognises($user, $this->request)) {
            return;
        }

        $session = $this->request->session();
        $session->put(SmsSignInCode::PENDING, $user->id);
        $session->put(SmsSignInCode::TENANT, $tenant->id);
        $session->forget(SmsSignInCode::PHONE);
        $phone = $this->codes->phoneOf($user);
        if ($phone !== null && $this->codes->resendIn($user) === 0) {
            $this->codes->send($user, $tenant, $phone);
        }
    }
}
