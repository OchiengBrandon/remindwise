<?php

declare(strict_types=1);

namespace App\Domain\Settings\Exceptions;

use InvalidArgumentException;

final class UnknownSetting extends InvalidArgumentException
{
    public static function key(string $key): self
    {
        return new self("Unknown or inactive setting [{$key}].");
    }
}
