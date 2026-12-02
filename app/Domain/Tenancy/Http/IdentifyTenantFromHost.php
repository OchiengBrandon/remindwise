<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Http;

use App\Domain\Tenancy\Support\TenantHostResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Global middleware. When the host identifies a tenant (custom domain or subdomain), the request
 * path is internally rewritten to the canonical `/t/{slug}/…` form so the same route definitions
 * serve all resolution modes. Generated URLs drop the prefix again (see ResolveTenant).
 */
final readonly class IdentifyTenantFromHost
{
    public const string ATTRIBUTE = 'tenant_host_slug';

    public function __construct(private TenantHostResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        $prefix = (string) config('remindwise.tenancy.path_prefix', 't');
        $path = trim($request->path(), '/');

        if ($path === $prefix || str_starts_with($path, $prefix.'/') || $this->isPassthrough($path)) {
            return $next($request);
        }

        $slug = $this->resolver->slugForHost($request->getHost());

        if ($slug === null) {
            return $next($request);
        }

        $query = $request->getQueryString();
        $uri = '/'.$prefix.'/'.$slug.($path === '' ? '' : '/'.$path).($query !== null ? '?'.$query : '');

        $rewritten = $request->duplicate(server: array_merge($request->server->all(), ['REQUEST_URI' => $uri]));
        $rewritten->attributes->set(self::ATTRIBUTE, $slug);

        app()->instance('request', $rewritten);

        return $next($rewritten);
    }

    private function isPassthrough(string $path): bool
    {
        $passthrough = config('remindwise.tenancy.host_passthrough_paths');

        foreach (is_array($passthrough) ? $passthrough : [] as $prefix) {
            if (is_string($prefix) && ($path === $prefix || str_starts_with($path, $prefix.'/'))) {
                return true;
            }
        }

        return false;
    }
}
