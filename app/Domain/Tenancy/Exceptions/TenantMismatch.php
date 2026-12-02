<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Exceptions;

use RuntimeException;

final class TenantMismatch extends RuntimeException
{
    public static function forModel(string $model, ?string $given, ?string $current): self
    {
        return new self("Refusing to write {$model} for tenant [{$given}] while tenant [{$current}] is active.");
    }
}
