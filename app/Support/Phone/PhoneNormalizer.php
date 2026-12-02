<?php

declare(strict_types=1);

namespace App\Support\Phone;

use App\Support\Facades\Settings;
use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/** E.164 normalisation with the workspace country (`localisation.country`) as default region. */
final class PhoneNormalizer
{
    public static function e164(?string $raw, ?string $country = null): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        try {
            $phone = new PhoneNumber(trim($raw), $country ?? Settings::get('localisation.country')->string());

            return $phone->isValid() ? $phone->formatE164() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
