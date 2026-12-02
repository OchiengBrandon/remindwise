<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Middleware;

use App\Domain\Identity\Support\SmsSignInCode;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Holds a signed-in user on the SMS code page until the code from RequireSmsSignInCode is entered. */
final class EnsureSmsSignInCode
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }
        $pending = $request->session()->get(SmsSignInCode::PENDING);
        if ($pending === null) {
            return $next($request);
        }
        if ($pending !== Auth::guard('web')->id()) {
            $request->session()->forget([SmsSignInCode::PENDING, SmsSignInCode::TENANT, SmsSignInCode::PHONE]);

            return $next($request);
        }
        if ($request->routeIs('sms-code.*', 'logout') || $request->is('platform', 'platform/*')) {
            return $next($request);
        }

        return to_route('sms-code.show');
    }
}
