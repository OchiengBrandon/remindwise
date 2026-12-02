<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Middleware;

use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Support\CurrentMembership;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `tenant.member` (after `auth` and `tenant`): the signed-in user must hold an
 * active membership in the resolved tenant. Records activity and the last-used tenant.
 */
final readonly class EnsureTenantMember
{
    public function __construct(
        private CurrentTenant $tenant,
        private CurrentMembership $membership,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $tenant = $this->tenant->require();

        if (! $user instanceof User || ! $user->isActive()) {
            Auth::guard('web')->logout();

            return redirect()->guest(route('login'));
        }

        $membership = $user->membershipIn($tenant);
        abort_if(! $membership instanceof Membership, 403, __('You are not a member of this workspace.'));

        $this->membership->set($membership);

        $touchAfter = config()->integer('remindwise.activity_touch_minutes');

        if ($membership->last_active_at === null || $membership->last_active_at->lt(now()->subMinutes($touchAfter))) {
            $membership->forceFill(['last_active_at' => now()])->saveQuietly();
        }

        if ($user->last_tenant_id !== $tenant->getKey()) {
            $user->forceFill(['last_tenant_id' => $tenant->getKey()])->saveQuietly();
        }

        return $next($request);
    }
}
