<?php

declare(strict_types=1);

namespace App\Models\Contracts;

/**
 * Marker for platform-owned records that reference a tenant (e.g. impersonation audit) but must
 * never be visible to or scoped by that tenant. Exempt from the BelongsToTenant structural rule.
 */
interface PlatformOwned {}
