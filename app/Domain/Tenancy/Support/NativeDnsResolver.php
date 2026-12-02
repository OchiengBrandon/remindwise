<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Support;

use App\Domain\Tenancy\Contracts\DnsResolver;

final class NativeDnsResolver implements DnsResolver
{
    public function txt(string $host): array
    {
        $records = @dns_get_record($host, DNS_TXT);
        if (! is_array($records)) {
            return [];
        }

        $values = [];
        foreach ($records as $record) {
            // Long TXT values arrive split into chunks; `txt` is the joined value when present.
            $value = $record['txt'] ?? (isset($record['entries']) && is_array($record['entries']) ? implode('', $record['entries']) : null);
            if (is_string($value)) {
                $values[] = trim($value);
            }
        }

        return $values;
    }
}
