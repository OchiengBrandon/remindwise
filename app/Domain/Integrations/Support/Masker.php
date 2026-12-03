<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Support;

use App\Domain\Integrations\Models\IntegrationConnection;
use App\Support\Facades\Settings;
use Illuminate\Support\Str;

/** Hides secret values (by field name, setting `integrations.logs.mask_keys`) before anything is logged. */
final class Masker
{
    private const string MASK = '••••';

    private const int MAX_STRING = 4000;

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function mask(array $data): array
    {
        $keys = array_map(strtolower(...), Settings::get('integrations.logs.mask_keys')->list());
        $walk = function (array $value) use (&$walk, $keys): array {
            foreach ($value as $k => $v) {
                $name = strtolower((string) $k);
                if (Str::contains($name, $keys)) {
                    $value[$k] = self::MASK;
                } elseif (is_array($v)) {
                    $value[$k] = $walk($v);
                } elseif (is_string($v) && mb_strlen($v) > self::MAX_STRING) {
                    $value[$k] = mb_substr($v, 0, self::MAX_STRING).'…';
                }
            }

            return $value;
        };

        return $walk($data);
    }

    /** Replaces every stored credential and token value of $connection found in $text. */
    public static function secrets(string $text, IntegrationConnection $connection): string
    {
        $values = array_filter(
            [...array_values($connection->credentials ?? []), ...array_values($connection->oauth_tokens ?? []), $connection->webhook_secret],
            static fn (mixed $v): bool => is_string($v) && mb_strlen($v) >= 6,
        );

        return $values === [] ? $text : str_replace($values, self::MASK, $text);
    }

    /** Masks query-string secrets in a URL. */
    public static function url(string $url): string
    {
        $parts = parse_url($url);
        if (! isset($parts['query'])) {
            return $url;
        }
        parse_str($parts['query'], $query);

        return strtok($url, '?').'?'.http_build_query(self::mask($query));
    }
}
