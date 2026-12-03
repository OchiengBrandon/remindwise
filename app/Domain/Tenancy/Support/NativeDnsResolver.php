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

    public function mx(string $host): array
    {
        return $this->targets($host, DNS_MX);
    }

    public function cname(string $host): array
    {
        return $this->targets($host, DNS_CNAME);
    }

    /** @return list<string> */
    private function targets(string $host, int $type): array
    {
        $records = @dns_get_record($host, $type);
        if (! is_array($records)) {
            return [];
        }

        $values = [];
        foreach ($records as $record) {
            if (isset($record['target']) && is_string($record['target'])) {
                $values[] = rtrim(mb_strtolower($record['target']), '.');
            }
        }

        return $values;
    }
}
