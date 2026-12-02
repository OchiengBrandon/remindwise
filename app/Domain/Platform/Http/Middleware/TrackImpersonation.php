<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Middleware;

use App\Domain\Platform\Actions\StopImpersonation;
use App\Domain\Platform\Models\Impersonation;
use App\Domain\Platform\Support\ImpersonationSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web middleware: while impersonating, every request is tagged with `impersonated_by` (log/audit
 * Context) and the session ends automatically when the time box expires or the operator signs out.
 */
final readonly class TrackImpersonation
{
    public function __construct(
        private ImpersonationSession $session,
        private StopImpersonation $stop,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->session->active()) {
            return $next($request);
        }

        $impersonation = $this->session->current();
        $operatorStillSignedIn = Auth::guard('platform')->id() === $impersonation?->platform_user_id;

        if (! $impersonation instanceof Impersonation || ! $impersonation->isActive() || ! $operatorStillSignedIn || Auth::guard('web')->id() !== $impersonation->user_id) {
            $this->stop->handle($impersonation instanceof Impersonation && $impersonation->expires_at->isPast() ? Impersonation::ENDED_EXPIRED : Impersonation::ENDED_INVALID);
            Inertia::flash('toast', ['type' => 'info', 'message' => __('The impersonation session has ended.')]);

            return to_route(Auth::guard('platform')->check() ? 'platform.tenants.index' : 'login');
        }

        Context::add('impersonated_by', $impersonation->platform_user_id);
        Context::add('impersonation_id', $impersonation->getKey());

        return $next($request);
    }
}
