<?php

declare(strict_types=1);

namespace App\Domain\Email\Support;

/** Email address clean-up: trimmed, lower-case domain, and null when it is not a usable address. */
final class EmailAddress
{
    public static function normalize(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        [$local, $domain] = explode('@', $value, 2);

        return $local.'@'.mb_strtolower($domain);
    }

    public static function domainOf(string $email): string
    {
        return mb_strtolower(substr((string) strrchr($email, '@'), 1));
    }
}
