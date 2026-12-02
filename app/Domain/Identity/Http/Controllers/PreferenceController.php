<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Support\CurrentMembership;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Per-user UI preferences: interface language and the active branch within a workspace. */
final class PreferenceController extends Controller
{
    public function locale(Request $request): RedirectResponse
    {
        $data = $request->validate(['locale' => ['required', Rule::in(config()->array('remindwise.locales'))]]);
        $this->authUser($request)->forceFill(['locale' => $data['locale']])->save();

        return back();
    }

    public function branch(Request $request, CurrentMembership $membership): RedirectResponse
    {
        $data = $request->validate(['branch_id' => ['nullable', 'string']]);
        $branchId = $data['branch_id'] ?? null;

        if ($branchId !== null) {
            $branch = Branch::query()->active()->whereKey($branchId)->firstOrFail();
            abort_unless($membership->canAccessBranch($branch->getKey()), 403);
        }

        $request->session()->put(self::branchSessionKey(), $branchId);

        return back();
    }

    public static function branchSessionKey(): string
    {
        return 'current_branch.'.resolve(CurrentTenant::class)->id();
    }
}
