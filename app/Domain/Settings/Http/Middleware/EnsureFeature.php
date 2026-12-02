<?php

declare(strict_types=1);

namespace App\Domain\Settings\Http\Middleware;

use App\Domain\Tenancy\Support\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

/**
 * `feature:<key>[,<key>…]` route middleware (spec 02 §4): every listed feature must be on for the
 * current tenant (or the platform outside a workspace). Switched-off features look absent: 404.
 */
final readonly class EnsureFeature
{
    public function __construct(private CurrentTenant $tenant) {}

    public function handle(Request $request, Closure $next, string ...$features): Response
    {
        $scope = Feature::for($this->tenant->get());

        foreach ($features as $feature) {
            abort_unless($scope->active($feature), 404);
        }

        return $next($request);
    }
}
