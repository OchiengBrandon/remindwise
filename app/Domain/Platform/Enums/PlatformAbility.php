<?php

declare(strict_types=1);

namespace App\Domain\Platform\Enums;

enum PlatformAbility: string
{
    case ViewTenants = 'platform.tenants.view';
    case ManageTenants = 'platform.tenants.manage';
    case ChangeTenantPlan = 'platform.tenants.plan';
    case Impersonate = 'platform.impersonate';
    case ManagePlans = 'platform.plans.manage';
    case ManagePlatformUsers = 'platform.users.manage';
    case ManageSettings = 'platform.settings.manage';
    case ViewHealth = 'platform.health.view';
    case ManageHealth = 'platform.health.manage';
    case ViewAudit = 'platform.audit.view';
}
