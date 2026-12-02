<?php

declare(strict_types=1);

namespace App\Domain\Ops\Http\Middleware;

use App\Domain\Ops\Contracts\OpsSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards `/_ops/*` (spec 24 §5): disabled (404) without DEPLOY_HOOK_TOKEN, bearer token compared in
 * constant time, optional IP/CIDR allowlist.
 */
final readonly class VerifyDeployToken
{
    public function __construct(private OpsSettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = config('remindwise.deploy_hook_token');
        abort_unless(is_string($token) && $token !== '', 404);

        $given = $request->bearerToken();
        abort_unless(is_string($given) && hash_equals($token, $given), 401);

        $allowed = $this->settings->deployHookIps();
        abort_if($allowed !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowed), 403);

        return $next($request);
    }
}
