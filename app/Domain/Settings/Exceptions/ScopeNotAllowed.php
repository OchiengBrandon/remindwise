<?php

declare(strict_types=1);

namespace App\Domain\Settings\Exceptions;

use App\Domain\Settings\Support\Scope;
use InvalidArgumentException;

final class ScopeNotAllowed extends InvalidArgumentException
{
    public static function for(string $key, Scope $scope): self
    {
        return new self("Setting [{$key}] cannot be set at the [{$scope->type->value}] scope.");
    }
}
