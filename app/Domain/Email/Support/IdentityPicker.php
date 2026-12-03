<?php

declare(strict_types=1);

namespace App\Domain\Email\Support;

use App\Domain\Email\Models\EmailIdentity;

/** Chooses the "From" identity for a message: the one asked for, else the best match for branch and category. */
final class IdentityPicker
{
    public static function pick(string $category, ?string $branchId, ?string $identityId = null): ?EmailIdentity
    {
        if ($identityId !== null) {
            $chosen = EmailIdentity::query()->whereKey($identityId)->first();

            return $chosen !== null && $chosen->allows($category) ? $chosen : null;
        }

        return EmailIdentity::query()->get()
            ->filter(static fn (EmailIdentity $i): bool => $i->allows($category) && ($i->branch_id === null || $i->branch_id === $branchId))
            ->sortBy(static fn (EmailIdentity $i): string => sprintf(
                '%d%d%d',
                $i->branch_id === $branchId && $branchId !== null ? 0 : 1,
                $i->categories_allowed !== null && $i->categories_allowed !== [] ? 0 : 1,
                $i->is_default ? 0 : 1,
            ))
            ->first();
    }
}
