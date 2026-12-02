<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Middleware;

use App\Domain\Identity\Contracts\SecuritySettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Applies the `security.session_lifetime` setting before the session starts. */
final readonly class ApplySessionLifetime
{
    public function __construct(private SecuritySettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        config(['session.lifetime' => $this->settings->sessionLifetimeMinutes()]);

        return $next($request);
    }
}
