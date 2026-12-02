<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Audit\Support\Audit;
use App\Domain\Identity\Enums\MembershipStatus;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\Role;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a usable invitation into an active membership with its roles and branch access.
 * Creates the user account when the email is new (accepting proves email ownership).
 */
final readonly class AcceptInvitation
{
    public function __construct(private CurrentTenant $current) {}

    /** @param array{name: string, password: string}|null $newAccount */
    public function handle(Invitation $invitation, ?User $user, ?array $newAccount): User
    {
        if (! $invitation->isUsable()) {
            throw ValidationException::withMessages(['invitation' => __('This invitation is no longer valid.')]);
        }

        $tenant = $this->current->withoutTenant(static fn (): Tenant => Tenant::query()->findOrFail($invitation->tenant_id));

        return DB::transaction(fn (): User => $this->current->runAs($tenant, function () use ($invitation, $user, $newAccount, $tenant): User {
            if (! $user instanceof User) {
                if ($newAccount === null) {
                    throw ValidationException::withMessages(['name' => __('Please choose your name and password.')]);
                }

                $user = User::query()->create([
                    'name' => $newAccount['name'],
                    'email' => $invitation->email,
                    'password' => $newAccount['password'],
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();
            } elseif (strcasecmp($user->email, $invitation->email) !== 0) {
                throw ValidationException::withMessages(['invitation' => __('This invitation was sent to a different email address.')]);
            }

            $membership = Membership::query()->firstOrNew(['tenant_id' => $tenant->getKey(), 'user_id' => $user->getKey()]);
            $membership->fill([
                'status' => MembershipStatus::Active,
                'branch_ids' => $invitation->branch_ids,
                'title' => $invitation->title ?? $membership->title,
                'is_owner' => $invitation->is_owner || $membership->is_owner,
                'invited_by' => $invitation->invited_by,
                'invited_at' => $invitation->created_at,
                'joined_at' => now(),
            ])->save();

            $roles = Role::query()->whereIn('name', $invitation->role_names)->get();
            $user->syncRoles($roles);

            $invitation->forceFill(['accepted_at' => now(), 'accepted_user_id' => $user->getKey()])->save();

            Audit::record('user_joined', 'Joined the workspace', $membership, $user, new: [
                'roles' => $roles->pluck('name')->values()->all(),
                'branch_ids' => $invitation->branch_ids,
                'is_owner' => $membership->is_owner,
            ]);

            return $user;
        }));
    }
}
