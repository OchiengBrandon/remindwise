<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Interface language: the user's choice, else the app default (tenant locale setting from M02). */
final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $supported = config()->array('remindwise.locales');

        if ($user instanceof User && is_string($user->locale) && in_array($user->locale, $supported, true)) {
            app()->setLocale($user->locale);
        }

        return $next($request);
    }
}
