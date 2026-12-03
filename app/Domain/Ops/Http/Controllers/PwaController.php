<?php

declare(strict_types=1);

namespace App\Domain\Ops\Http\Controllers;

use App\Domain\Ops\Support\PwaPresenter;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Web manifest, service worker and offline page (installable app). Public, no session needed. */
final class PwaController extends Controller
{
    public function manifest(Request $request, PwaPresenter $pwa): JsonResponse
    {
        abort_unless($pwa->enabled(), 404);

        return response()->json($pwa->manifest($request), 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function serviceWorker(PwaPresenter $pwa): Response
    {
        abort_unless($pwa->enabled(), 404);

        return response($pwa->serviceWorker(), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Service-Worker-Allowed' => '/',
        ]);
    }

    public function offline(Request $request, PwaPresenter $pwa): Response
    {
        $lang = $request->query('lang');
        if (is_string($lang) && in_array($lang, config()->array('remindwise.locales'), true)) {
            app()->setLocale($lang);
        }

        return response()->view('pwa.offline', $pwa->offlineBranding($request), 200, [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
