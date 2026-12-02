<?php

declare(strict_types=1);

namespace App\Domain\Platform\Enums;

/** Platform operator roles (spec 01 §3 platform_users.role) and what each may do. */
enum PlatformRole: string
{
    case Owner = 'owner';
    case Support = 'support';
    case Billing = 'billing';
    case Readonly = 'readonly';

    public function can(PlatformAbility $ability): bool
    {
        return match ($this) {
            self::Owner => true,
            self::Support => in_array($ability, [PlatformAbility::ViewTenants, PlatformAbility::ManageTenants, PlatformAbility::Impersonate, PlatformAbility::ViewHealth, PlatformAbility::ManageHealth, PlatformAbility::ViewAudit], true),
            self::Billing => in_array($ability, [PlatformAbility::ViewTenants, PlatformAbility::ManagePlans, PlatformAbility::ChangeTenantPlan, PlatformAbility::ViewHealth], true),
            self::Readonly => in_array($ability, [PlatformAbility::ViewTenants, PlatformAbility::ViewHealth, PlatformAbility::ViewAudit], true),
        };
    }
}
