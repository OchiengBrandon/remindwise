<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Models\Membership;
use App\Models\User;
use Illuminate\Support\Collection;

/** Active members of the current workspace who hold a permission (owners hold all). */
final class StaffDirectory
{
    /** @return Collection<int, User> */
    public function withPermission(string $permission): Collection
    {
        return Membership::query()->active()->with('user')->get()
            ->filter(fn (Membership $m): bool => $m->user instanceof User && $m->user->isActive()
                && ($m->is_owner || $m->user->hasPermissionTo($permission)))
            ->map(fn (Membership $m): ?User => $m->user)
            ->filter()
            ->values();
    }
}
