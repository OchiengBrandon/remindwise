<?php

declare(strict_types=1);

namespace App\Domain\Live\Http;

use App\Domain\Live\Support\LiveStamps;
use App\Domain\Messaging\Support\ProviderBalance;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tiny "what changed?" endpoint behind live screens: returns the stamps of the channels asked for.
 * Asking for `balance` also keeps the SMS credit balance fresh while that screen is open.
 */
final class LiveController extends Controller
{
    public function __invoke(Request $request, LiveStamps $stamps, CurrentTenant $tenant, ProviderBalance $balance): JsonResponse
    {
        $asked = array_values(array_filter(
            explode(',', (string) $request->query('channels', '')),
            static fn (string $c): bool => in_array($c, [...LiveStamps::TENANT_CHANNELS, ...LiveStamps::USER_CHANNELS], true),
        ));
        $user = $request->user();
        abort_if($user === null, 401);

        // A screen showing the credit balance is open: ask the provider again once the figure is old.
        if (in_array('balance', $asked, true)) {
            $balance->refreshDefaultAfterResponse();
        }

        return response()->json(['stamps' => $stamps->stamps((string) $tenant->id(), $user->getAuthIdentifier(), $asked)], 200, [
            'Cache-Control' => 'no-store',
        ]);
    }
}
