<?php

declare(strict_types=1);

namespace App\Support\Crypto;

/** HMAC blind index for encrypted columns: exact-match lookup without storing plaintext (spec 04 §1). */
final class BlindIndex
{
    public static function of(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return hash_hmac('sha256', mb_strtolower(trim($value)), (string) config('app.key'));
    }
}
