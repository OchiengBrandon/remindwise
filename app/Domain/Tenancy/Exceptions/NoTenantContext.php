<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Exceptions;

use RuntimeException;

final class NoTenantContext extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This operation requires a tenant context, but none is set.');
    }
}
