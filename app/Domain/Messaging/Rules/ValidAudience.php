<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Rules;

use App\Domain\Messaging\Support\Audience;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A named audience rule or `group:<id>` of an active group in this workspace. */
final class ValidAudience implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Audience::isValid($value)) {
            $fail('validation.in')->translate();
        }
    }
}
