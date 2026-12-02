<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Middleware;

use App\Domain\Platform\Enums\PlatformAbility;
use App\Domain\Platform\Models\PlatformUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** `platform.can:<ability>` — signed-in, active platform operator with the ability (spec 01 §6). */
final class AuthorizePlatform
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $operator = Auth::guard('platform')->user();

        if (! $operator instanceof PlatformUser || ! $operator->isActive()) {
            Auth::guard('platform')->logout();

            return redirect()->guest(route('platform.login'));
        }

        abort_unless($operator->allows(PlatformAbility::from($ability)), 403);

        return $next($request);
    }
}
