<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Identity\Enums\MembershipStatus;
use App\Domain\Identity\Models\Membership;
use App\Domain\Platform\Actions\StartImpersonation;
use App\Domain\Platform\Actions\StopImpersonation;
use App\Domain\Platform\Models\Impersonation;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class ImpersonationController extends Controller
{
    /** Active members the operator may impersonate (for the picker). */
    public function members(Tenant $tenant): JsonResponse
    {
        $members = Membership::acrossTenants()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', MembershipStatus::Active->value)
            ->with('user:id,name,email,status')
            ->get()
            ->filter(static fn (Membership $m): bool => $m->user?->isActive() ?? false)
            ->map(static fn (Membership $m): array => ['id' => $m->user_id, 'name' => $m->user?->name, 'email' => $m->user?->email, 'is_owner' => $m->is_owner])
            ->values();

        return response()->json(['members' => $members]);
    }

    public function start(Request $request, Tenant $tenant, StartImpersonation $start): RedirectResponse
    {
        $max = config()->integer('remindwise.security.impersonation_max_minutes');
        $data = $request->validate([
            'user_id' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'minutes' => ['required', 'integer', 'min:5', 'max:'.$max],
        ]);

        $operator = Auth::guard('platform')->user();
        abort_unless($operator instanceof PlatformUser, 401);
        $user = User::query()->whereKey($data['user_id'])->firstOrFail();

        $start->handle($operator, $tenant, $user, $data['reason'], (int) $data['minutes'], $request->ip());

        return to_route('dashboard', ['tenant' => $tenant->slug]);
    }

    public function stop(StopImpersonation $stop): RedirectResponse
    {
        $stop->handle(Impersonation::ENDED_STOPPED);

        return to_route('platform.tenants.index');
    }
}
