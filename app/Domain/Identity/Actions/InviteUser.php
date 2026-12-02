<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Contracts\SecuritySettings;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Notifications\UserInvited;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Creates (or replaces) a pending invitation and emails a single-use link (spec 01 §5). */
final readonly class InviteUser
{
    public function __construct(private SecuritySettings $settings) {}

    /**
     * @param  list<string>  $roleNames
     * @param  list<string>|null  $branchIds
     */
    public function handle(Tenant $tenant, ?User $inviter, string $email, array $roleNames, ?array $branchIds, ?string $title = null, bool $asOwner = false, ?string $inviterName = null): Invitation
    {
        $email = Str::lower(trim($email));
        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null && $existing->membershipIn($tenant) !== null) {
            throw ValidationException::withMessages(['email' => __('This person is already a member of the workspace.')]);
        }

        [$invitation, $token] = DB::transaction(function () use ($tenant, $inviter, $email, $roleNames, $branchIds, $title, $asOwner): array {
            Invitation::acrossTenants()->where('tenant_id', $tenant->getKey())->where('email', $email)->pending()->update(['revoked_at' => now()]);

            $token = Str::random(64);
            $invitation = Invitation::acrossTenants()->create([
                'tenant_id' => $tenant->getKey(),
                'email' => $email,
                'role_names' => array_values($roleNames),
                'branch_ids' => $branchIds === null ? null : array_values($branchIds),
                'title' => $title,
                'is_owner' => $asOwner,
                'token_hash' => Invitation::hashToken($token),
                'expires_at' => now()->addHours($this->settings->invitationTtlHours()),
                'invited_by' => $inviter?->getKey(),
                'send_count' => 1,
                'last_sent_at' => now(),
            ]);

            return [$invitation, $token];
        });

        $this->send($invitation, $tenant, $token, $inviterName ?? $inviter?->name);

        return $invitation;
    }

    /** Issue a fresh token (old link stops working) and extend the expiry. */
    public function resend(Invitation $invitation, Tenant $tenant, ?User $inviter): Invitation
    {
        if ($invitation->accepted_at !== null || $invitation->revoked_at !== null) {
            throw ValidationException::withMessages(['invitation' => __('Only pending invitations can be resent.')]);
        }

        $token = Str::random(64);
        $invitation->forceFill([
            'token_hash' => Invitation::hashToken($token),
            'expires_at' => now()->addHours($this->settings->invitationTtlHours()),
            'send_count' => $invitation->send_count + 1,
            'last_sent_at' => now(),
        ])->save();

        $this->send($invitation, $tenant, $token, $inviter?->name);

        return $invitation;
    }

    private function send(Invitation $invitation, Tenant $tenant, string $token, ?string $inviterName): void
    {
        Notification::route('mail', $invitation->email)->notify(new UserInvited(
            $invitation,
            $tenant,
            route('invitations.show', ['token' => $token]),
            $inviterName,
        ));
    }
}
