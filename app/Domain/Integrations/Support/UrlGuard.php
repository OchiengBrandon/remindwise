<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Support;

use App\Domain\Integrations\Exceptions\IntegrationException;
use App\Support\Facades\Settings;

/**
 * Stops integration URLs from reaching the server itself or the private network (SSRF), unless the
 * platform allows private hosts (`integrations.http.allow_private_hosts`, e.g. an EMR on the LAN).
 */
final class UrlGuard
{
    public static function assertAllowed(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = trim((string) ($parts['host'] ?? ''), '[]');
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new IntegrationException(__('Enter a full web address starting with https://.'));
        }
        if (Settings::get('integrations.http.allow_private_hosts')->bool()) {
            return;
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (gethostbynamel($host) ?: []);
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new IntegrationException(__('That address points to a private network and is not allowed.'));
            }
        }
    }
}
