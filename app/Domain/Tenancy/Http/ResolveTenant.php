<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Http;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `tenant` for the `/t/{tenant}` group: loads the tenant, refuses inaccessible
 * tenants, sets the CurrentTenant context and URL defaults, and hides the `{tenant}` parameter
 * from controllers.
 */
final readonly class ResolveTenant
{
    public function __construct(private CurrentTenant $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        abort_unless($route instanceof Route, 404);

        $slug = $route->parameter('tenant');
        $slug = $slug instanceof Tenant ? $slug->slug : $slug;
        abort_unless(is_string($slug) && $slug !== '', 404);

        $tenant = $this->current->withoutTenant(
            static fn (): ?Tenant => Tenant::query()->where('slug', $slug)->first(),
        );

        abort_if($tenant === null, 404);
        abort_unless($tenant->isAccessible(), 403, __('This workspace is not available.'));

        $this->current->set($tenant);
        $route->forgetParameter('tenant');
        URL::defaults(['tenant' => $tenant->slug]);

        if ($request->attributes->get(IdentifyTenantFromHost::ATTRIBUTE) === $tenant->slug) {
            $prefix = '/'.config('remindwise.tenancy.path_prefix', 't').'/'.$tenant->slug;

            URL::formatPathUsing(static fn (string $path): string => str_starts_with($path, $prefix)
                ? (substr($path, strlen($prefix)) ?: '/')
                : $path);
        }

        return $next($request);
    }

    /** Never leak a tenant context into the next request handled by the same process. */
    public function terminate(): void
    {
        $this->current->forget();
    }
}
