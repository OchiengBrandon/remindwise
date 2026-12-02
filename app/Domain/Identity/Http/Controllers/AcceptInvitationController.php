<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Actions\AcceptInvitation;
use App\Domain\Identity\Http\Requests\AcceptInvitationRequest;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** Public invitation landing + acceptance (`/invitations/{token}`). */
final class AcceptInvitationController extends Controller
{
    public function show(Request $request, string $token, CurrentTenant $current): Response
    {
        $invitation = $this->find($token, $current);
        $tenant = $invitation instanceof Invitation ? $current->withoutTenant(static fn (): ?Tenant => Tenant::query()->find($invitation->tenant_id)) : null;
        $user = $request->user();

        return Inertia::render('auth/accept-invitation', [
            'token' => $token,
            'invitation' => ! $invitation instanceof Invitation || $tenant === null ? null : [
                'email' => $invitation->email,
                'workspace' => $tenant->name,
                'state' => $invitation->state(),
                'expires_at' => $invitation->expires_at->toIso8601String(),
                'account_exists' => User::query()->where('email', $invitation->email)->exists(),
            ],
            'signed_in_as' => $user instanceof User ? $user->email : null,
        ]);
    }

    public function accept(AcceptInvitationRequest $request, string $token, AcceptInvitation $accept, CurrentTenant $current): RedirectResponse
    {
        $invitation = $this->find($token, $current);
        abort_if(! $invitation instanceof Invitation, 404);

        $signedIn = $request->user();
        $user = $signedIn instanceof User ? $signedIn : null;

        if (! $user instanceof User && User::query()->where('email', $invitation->email)->exists()) {
            return redirect()->guest(route('login'))->with('status', __('Sign in to accept the invitation.'));
        }

        $user = $accept->handle($invitation, $user, $user instanceof User ? null : [
            'name' => $request->string('name')->toString(),
            'password' => $request->string('password')->toString(),
        ]);

        if (! Auth::check()) {
            Auth::login($user);
            $request->session()->regenerate();
        }

        $slug = $current->withoutTenant(static fn (): string => Tenant::query()->findOrFail($invitation->tenant_id)->slug);

        return to_route('dashboard', ['tenant' => $slug]);
    }

    private function find(string $token, CurrentTenant $current): ?Invitation
    {
        return $current->withoutTenant(static fn (): ?Invitation => Invitation::query()
            ->where('token_hash', Invitation::hashToken($token))
            ->first());
    }
}
