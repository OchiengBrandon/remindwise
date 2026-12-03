<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Audit\Support\Audit;
use App\Domain\Identity\Support\SmsSignInCode;
use App\Domain\Identity\Support\TrustedDevices;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Facades\Settings;
use App\Support\Phone\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Second sign-in step: add a mobile number when missing, then enter the code sent to it by SMS. */
final class SmsCodeController extends Controller
{
    public function __construct(private readonly SmsSignInCode $codes, private readonly TrustedDevices $devices) {}

    public function show(Request $request): Response
    {
        $user = $this->user($request);
        $phone = $this->currentPhone($request, $user);

        return Inertia::render('auth/sms-code', [
            'needs_phone' => $phone === null,
            'can_change_phone' => $this->codes->phoneOf($user) === null,
            'phone' => $phone === null ? null : SmsSignInCode::mask($phone),
            'resend_in' => $this->codes->resendIn($user),
            'length' => Settings::get('security.sms_code.length')->int(),
            'trust_days' => ($tenant = Tenant::query()->whereKey($request->session()->get(SmsSignInCode::TENANT))->first()) instanceof Tenant
                ? Settings::for($tenant)->get('security.sms_code.trust_days')->int() : 0,
        ]);
    }

    public function phone(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_if($this->codes->phoneOf($user) !== null, 403);
        $request->merge(['phone' => PhoneNormalizer::e164($request->string('phone')->toString()) ?? $request->input('phone')]);
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/', Rule::unique(User::class)->ignore($user->id)],
        ]);
        $request->session()->put(SmsSignInCode::PHONE, $data['phone']);
        $this->sendTo($request, $user, $data['phone'], 'phone');

        return to_route('sms-code.show');
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $phone = $this->currentPhone($request, $user);
        abort_if($phone === null, 409);
        $this->sendTo($request, $user, $phone, 'code');

        return to_route('sms-code.show');
    }

    public function changePhone(Request $request): RedirectResponse
    {
        abort_if($this->codes->phoneOf($this->user($request)) !== null, 403);
        $request->session()->forget(SmsSignInCode::PHONE);

        return to_route('sms-code.show');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $phone = $this->currentPhone($request, $user);
        $data = $request->validate(['code' => ['required', 'string', 'max:12'], 'trust' => ['sometimes', 'boolean']]);
        if ($phone === null || ! $this->codes->verify($user, $phone, $data['code'])) {
            throw ValidationException::withMessages(['code' => __('That code is wrong or has expired. Check the SMS or send a new code.')]);
        }

        $session = $request->session();
        if ($session->has(SmsSignInCode::PHONE)) {
            $user->forceFill(['phone' => $phone])->save();
            Audit::record('auth.phone_verified', 'Mobile number added at sign-in', $user, $user);
        }
        $tenant = Tenant::query()->whereKey($session->get(SmsSignInCode::TENANT))->first();
        $session->forget([SmsSignInCode::PENDING, SmsSignInCode::TENANT, SmsSignInCode::PHONE]);
        Audit::record('auth.sms_code_verified', 'Sign-in confirmed with an SMS code', $user, $user);

        $days = $tenant instanceof Tenant ? Settings::for($tenant)->get('security.sms_code.trust_days')->int() : 0;
        if ($days > 0 && ($data['trust'] ?? false)) {
            Cookie::queue($this->devices->trust($user, $request, $days));
        }

        return redirect()->intended(route('workspaces.index'));
    }

    private function sendTo(Request $request, User $user, string $phone, string $field): void
    {
        $wait = $this->codes->resendIn($user);
        if ($wait > 0) {
            throw ValidationException::withMessages([$field => __('Please wait :seconds seconds before asking for another code.', ['seconds' => $wait])]);
        }
        $tenant = Tenant::query()->whereKey($request->session()->get(SmsSignInCode::TENANT))->first() ?? $this->codes->tenantFor($user);
        abort_if($tenant === null, 409);
        $this->codes->send($user, $tenant, $phone);
    }

    private function currentPhone(Request $request, User $user): ?string
    {
        $pending = $request->session()->get(SmsSignInCode::PHONE);

        return is_string($pending) ? $pending : $this->codes->phoneOf($user);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $request->session()->get(SmsSignInCode::PENDING) === $user->id, 404);

        return $user;
    }
}
