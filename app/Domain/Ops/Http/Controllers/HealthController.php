<?php

declare(strict_types=1);

namespace App\Domain\Ops\Http\Controllers;

use App\Domain\Ops\Contracts\OpsSettings;
use App\Domain\Ops\Support\HealthReport;
use App\Domain\Ops\Support\HealthStatus;
use App\Domain\Platform\Enums\PlatformAbility;
use App\Domain\Platform\Models\PlatformUser;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * `/health` (spec 20 §4): full check report for operators (session) and machines (bearer token —
 * uptime monitors, the deploy pipeline). 503 when any check is failing; `/up` stays the bare probe.
 */
final class HealthController extends Controller
{
    public function __invoke(Request $request, HealthReport $report, OpsSettings $settings): JsonResponse
    {
        abort_unless($this->authorised($request, $settings), 401);

        $result = $report->run();

        return response()->json($result, $result['status'] === HealthStatus::Failing->value ? 503 : 200)
            ->header('Cache-Control', 'no-store');
    }

    private function authorised(Request $request, OpsSettings $settings): bool
    {
        $token = $settings->healthToken();
        $given = $request->bearerToken();
        if ($token !== null && is_string($given) && hash_equals($token, $given)) {
            return true;
        }

        $operator = Auth::guard('platform')->user();

        return $operator instanceof PlatformUser && $operator->isActive() && $operator->allows(PlatformAbility::ViewHealth);
    }
}
