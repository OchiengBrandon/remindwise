<?php

declare(strict_types=1);

namespace App\Domain\Live\Http;

use App\Domain\Live\Support\LiveStamps;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tiny "what changed?" endpoint behind live screens: returns the stamps of the channels asked for. */
final class LiveController extends Controller
{
    public function __invoke(Request $request, LiveStamps $stamps, CurrentTenant $tenant): JsonResponse
    {
        $asked = array_values(array_filter(
            explode(',', (string) $request->query('channels', '')),
            static fn (string $c): bool => in_array($c, [...LiveStamps::TENANT_CHANNELS, ...LiveStamps::USER_CHANNELS], true),
        ));
        $user = $request->user();
        abort_if($user === null, 401);

        return response()->json(['stamps' => $stamps->stamps((string) $tenant->id(), $user->getAuthIdentifier(), $asked)], 200, [
            'Cache-Control' => 'no-store',
        ]);
    }
}
