<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;

final class CurrencyMismatchException extends InvalidArgumentException
{
    public function __construct(string $left, string $right)
    {
        parent::__construct("Cannot combine {$left} with {$right}.");
    }
}
