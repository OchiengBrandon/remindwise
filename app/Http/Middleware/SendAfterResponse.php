<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Messaging\Support\OutboxKick;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Lets messages queued during this web request go out right after the response (see OutboxKick). */
final readonly class SendAfterResponse
{
    public function __construct(private OutboxKick $kick) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $this->kick->enterRequest();

        return $next($request);
    }

    public function terminate(): void
    {
        $this->kick->leaveRequest();
    }
}
