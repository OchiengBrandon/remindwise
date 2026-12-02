<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Actions\InviteUser;
use App\Domain\Identity\Http\Requests\InviteUserRequest;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class InvitationController extends Controller
{
    public function store(InviteUserRequest $request, InviteUser $invite, CurrentTenant $current): RedirectResponse
    {
        $title = $request->validated('title');

        $invite->handle(
            $current->require(),
            $this->authUser($request),
            $request->string('email')->toString(),
            $request->roleNames(),
            $request->branchIds(),
            is_string($title) ? $title : null,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent.')]);

        return back();
    }

    public function resend(Request $request, Invitation $invitation, InviteUser $invite, CurrentTenant $current): RedirectResponse
    {
        Gate::authorize('users.manage');

        $user = $request->user();
        $invite->resend($invitation, $current->require(), $user instanceof User ? $user : null);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation resent.')]);

        return back();
    }

    public function destroy(Invitation $invitation): RedirectResponse
    {
        Gate::authorize('users.manage');

        $invitation->forceFill(['revoked_at' => now()])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation revoked.')]);

        return back();
    }
}
