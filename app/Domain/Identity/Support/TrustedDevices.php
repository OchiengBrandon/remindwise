<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Audit\Support\Audit;
use App\Domain\Identity\Models\TrustedDevice;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/** Browsers that may skip the SMS sign-in code: opt-in, time-limited, browser-bound, revocable. */
final readonly class TrustedDevices
{
    public const string COOKIE = 'rw_trusted_device';

    public function __construct(private Clock $clock, private BrowserSessions $sessions) {}

    /** Trusts the requesting browser for $days and returns the cookie to set. */
    public function trust(User $user, Request $request, int $days): Cookie
    {
        $token = Str::random(64);
        $agent = (string) $request->userAgent();
        $device = TrustedDevice::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'user_agent_hash' => hash('sha256', $agent),
            'label' => trim($this->sessions->browser($agent).' · '.$this->sessions->platform($agent)),
            'ip_address' => $request->ip(),
            'last_used_at' => $this->clock->now(),
            'expires_at' => $this->clock->now()->addDays($days),
        ]);
        Audit::record('auth.device_trusted', 'Browser trusted for sign-in', $device, $user, extra: ['days' => $days]);

        return cookie(self::COOKIE, $token, $days * 24 * 60, '/', null, $request->isSecure(), true, false, 'strict');
    }

    /** True when the request carries a live trust token of $user issued to this same browser. */
    public function recognises(User $user, Request $request): bool
    {
        $token = $request->cookies->getString(self::COOKIE);
        if ($token === '') {
            return false;
        }
        $device = TrustedDevice::query()->where('token_hash', hash('sha256', $token))->first();
        $now = $this->clock->now();
        if ($device === null || $device->user_id !== $user->id || $device->revoked_at !== null || $device->expires_at->lessThanOrEqualTo($now)
            || ! hash_equals($device->user_agent_hash, hash('sha256', (string) $request->userAgent()))) {
            return false;
        }
        $device->forceFill(['last_used_at' => $now, 'ip_address' => $request->ip()])->save();

        return true;
    }

    /** @return list<array{id: string, label: string, ip_address: string|null, last_used_at: string|null, expires_at: string}> */
    public function for(User $user): array
    {
        return array_values(TrustedDevice::query()->where('user_id', $user->id)->whereNull('revoked_at')->where('expires_at', '>', $this->clock->now())
            ->latest('last_used_at')->get()
            ->map(fn (TrustedDevice $d): array => [
                'id' => $d->id,
                'label' => $d->label,
                'ip_address' => $d->ip_address,
                'last_used_at' => $d->last_used_at?->toIso8601String(),
                'expires_at' => $d->expires_at->toIso8601String(),
            ])->all());
    }

    /** Revokes one device (when $id is given) or all of the user's devices; returns how many. */
    public function revoke(User $user, ?string $id = null): int
    {
        $count = TrustedDevice::query()->where('user_id', $user->id)->whereNull('revoked_at')
            ->when($id !== null, fn ($q) => $q->whereKey($id))
            ->update(['revoked_at' => $this->clock->now()]);
        if ($count > 0) {
            Audit::record('auth.devices_revoked', 'Trusted browsers removed', $user, $user, extra: ['count' => $count]);
        }

        return $count;
    }
}
