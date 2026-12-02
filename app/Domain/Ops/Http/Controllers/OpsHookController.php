<?php

declare(strict_types=1);

namespace App\Domain\Ops\Http\Controllers;

use App\Domain\Ops\Actions\ActivateRelease;
use App\Domain\Ops\Contracts\OpsSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Machine endpoints for deploys on hosts without SSH (spec 24 §4–5, §8). */
final class OpsHookController extends Controller
{
    public function deploy(Request $request, ActivateRelease $activate): JsonResponse
    {
        $data = $request->validate(['release' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/']]);

        try {
            $result = $activate->handle($data['release']);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'release' => $data['release'], 'output' => [$e->getMessage()]], 422);
        }

        return response()->json($result, $result['ok'] ? 200 : 500);
    }

    public function rollback(ActivateRelease $activate): JsonResponse
    {
        try {
            $result = $activate->rollback();
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'output' => [$e->getMessage()]], 422);
        }

        return response()->json($result, $result['ok'] ? 200 : 500);
    }

    /** CLI cannot clear PHP-FPM's OPcache on shared hosts; the web process can. */
    public function opcacheReset(): JsonResponse
    {
        $reset = function_exists('opcache_reset') && opcache_reset();

        return response()->json(['reset' => $reset]);
    }

    /** Serves public-disk files when the host forbids the public/storage symlink. */
    public function storage(string $path, OpsSettings $settings): StreamedResponse
    {
        $disk = Storage::disk('public');
        abort_if(str_contains($path, '..') || ! $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age='.$settings->storageCacheSeconds(),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
