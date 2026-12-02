<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/** Makes a tenant the user's active workspace and remembers it for the next sign-in. */
final class SwitchTenant
{
    /** @throws AuthorizationException */
    public function handle(User $user, Tenant $tenant): Tenant
    {
        if (! $tenant->isAccessible() || ! $user->membershipIn($tenant) instanceof Membership) {
            throw new AuthorizationException(__('You are not a member of this workspace.'));
        }

        if ($user->last_tenant_id !== $tenant->getKey()) {
            $user->forceFill(['last_tenant_id' => $tenant->getKey()])->save();
        }

        return $tenant;
    }
}
