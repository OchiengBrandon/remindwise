<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Ops\Support\PwaPresenter;
use App\Support\Theme\ThemeTokens;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as BladeView;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shares the theme with the root Blade view: the user's appearance choice (cookie) or the
 * branding default, the generated colour tokens and the density.
 */
class HandleAppearance
{
    public function __construct(private readonly ThemeTokens $theme) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $cookie = $request->cookie('appearance');

        // Resolved when the page renders, after the workspace is known, so its branding applies.
        View::composer('app', function (BladeView $view) use ($cookie): void {
            $view->with([
                'appearance' => in_array($cookie, ['light', 'dark', 'system'], true) ? $cookie : $this->theme->appearanceDefault(),
                'themeCss' => $this->theme->stylesheet(),
                'density' => $this->theme->density(),
                'themeColor' => $this->theme->themeColor(),
                'pwaEnabled' => resolve(PwaPresenter::class)->enabled(),
            ]);
        });

        return $next($request);
    }
}
