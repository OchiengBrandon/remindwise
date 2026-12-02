<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Audit\Support\Audit;
use App\Domain\Identity\Models\Membership;
use App\Domain\Platform\Models\Impersonation;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\ImpersonationSession;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Signs the operator in as a tenant user for a bounded time, with a recorded reason. */
final readonly class StartImpersonation
{
    public function __construct(private ImpersonationSession $session) {}

    public function handle(PlatformUser $operator, Tenant $tenant, User $user, string $reason, int $minutes, ?string $ip): Impersonation
    {
        if (! $tenant->isAccessible()) {
            throw ValidationException::withMessages(['tenant' => __('This workspace is not available.')]);
        }

        if (! $user->isActive() || ! $user->membershipIn($tenant) instanceof Membership) {
            throw ValidationException::withMessages(['user_id' => __('Choose an active member of this workspace.')]);
        }

        $impersonation = Impersonation::query()->create([
            'platform_user_id' => $operator->getKey(),
            'tenant_id' => $tenant->getKey(),
            'user_id' => $user->getKey(),
            'reason' => $reason,
            'ip_address' => $ip,
            'started_at' => now(),
            'expires_at' => now()->addMinutes($minutes),
        ]);

        Audit::record('impersonation_started', 'Impersonation started', $user, $operator, extra: [
            'impersonation_id' => $impersonation->getKey(),
            'reason' => $reason,
            'expires_at' => $impersonation->expires_at->toIso8601String(),
        ], tenantId: $tenant->getKey());

        // Mark the session first so login listeners know this is not a real sign-in by the user.
        $this->session->start($impersonation);
        Auth::guard('web')->login($user);

        return $impersonation;
    }
}
