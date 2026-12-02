<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Models\Membership;

/** The authenticated user's membership in the current tenant (request scoped). */
final class CurrentMembership
{
    private ?Membership $membership = null;

    public function set(?Membership $membership): void
    {
        $this->membership = $membership;
    }

    public function get(): ?Membership
    {
        return $this->membership;
    }

    /** @return list<string>|null null = no restriction (all branches) */
    public function allowedBranchIds(): ?array
    {
        return $this->membership?->branch_ids;
    }

    public function canAccessBranch(?string $branchId): bool
    {
        return $this->membership?->canAccessBranch($branchId) ?? false;
    }
}
