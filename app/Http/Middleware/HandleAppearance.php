<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Theme\ThemeTokens;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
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

        View::share('appearance', in_array($cookie, ['light', 'dark', 'system'], true) ? $cookie : $this->theme->appearanceDefault());
        View::share('themeCss', fn (): string => $this->theme->stylesheet());
        View::share('density', $this->theme->density());

        return $next($request);
    }
}
