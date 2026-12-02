<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Middleware;

use App\Domain\Identity\Contracts\SecuritySettings;
use App\Domain\Platform\Support\ImpersonationSession;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces `security.require_2fa_roles` (spec 01 §5) inside a tenant: members holding one of
 * those roles are sent to the security page until two-factor authentication is confirmed.
 */
final readonly class RequireTwoFactor
{
    public function __construct(
        private SecuritySettings $settings,
        private ImpersonationSession $impersonation,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $roles = $this->settings->requireTwoFactorRoles();

        // Operators impersonating a member are not asked to enrol the member's second factor.
        if (! $user instanceof User || $roles === [] || $user->two_factor_confirmed_at !== null || $this->impersonation->active()) {
            return $next($request);
        }

        if ($user->hasAnyRole($roles)) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('Your role requires two-factor authentication. Please enable it to continue.')]);

            return to_route('security.edit');
        }

        return $next($request);
    }
}
