<?php

declare(strict_types=1);

namespace App\Domain\Settings\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Support\Facades\Log;

/**
 * Secret setting values (spec 02 §2, §5): encrypted with APP_KEY before storage (so database rows
 * and cache entries never hold plaintext) and masked wherever a value is shown, logged or kept in
 * history.
 */
final readonly class SecretValues
{
    public const string MASK = '••••••••';

    /** Characters revealed at the end of long secrets, so people can tell keys apart. */
    private const int HINT_LENGTH = 4;

    private const int HINT_MIN_LENGTH = 12;

    public function __construct(private StringEncrypter $encrypter) {}

    public function encrypt(mixed $raw): ?string
    {
        return $raw === null ? null : $this->encrypter->encryptString((string) json_encode($raw));
    }

    /** Plain raw value, or null when the ciphertext cannot be read (e.g. APP_KEY rotated). */
    public function decrypt(mixed $stored, string $key): mixed
    {
        if (! is_string($stored)) {
            return null;
        }

        try {
            return json_decode($this->encrypter->decryptString($stored), true);
        } catch (DecryptException) {
            Log::warning('setting secret could not be decrypted', ['key' => $key]);

            return null;
        }
    }

    /** Display/history form: never the secret itself. */
    public static function mask(mixed $plain): ?string
    {
        if ($plain === null || $plain === '') {
            return null;
        }

        $string = is_scalar($plain) ? (string) $plain : (string) json_encode($plain);

        return mb_strlen($string) >= self::HINT_MIN_LENGTH
            ? self::MASK.mb_substr($string, -self::HINT_LENGTH)
            : self::MASK;
    }
}
