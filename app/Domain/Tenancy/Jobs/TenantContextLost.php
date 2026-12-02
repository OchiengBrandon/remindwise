<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Jobs;

use RuntimeException;

final class TenantContextLost extends RuntimeException
{
    public function __construct(string $tenantId)
    {
        parent::__construct("Tenant [{$tenantId}] no longer exists; job cannot run in its context.");
    }
}
