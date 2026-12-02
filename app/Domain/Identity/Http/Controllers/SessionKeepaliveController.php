<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Extends the session for the expiry warning (spec 23 §8 SessionExpiryModal). The session middleware
 * already touched the session; this reports whether a tenant user or operator is still signed in.
 */
final class SessionKeepaliveController
{
    public function __invoke(): JsonResponse
    {
        $authenticated = Auth::guard('web')->check() || Auth::guard('platform')->check();

        return response()->json(['authenticated' => $authenticated], $authenticated ? 200 : 401);
    }
}
