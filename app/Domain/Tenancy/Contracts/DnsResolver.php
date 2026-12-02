<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Contracts;

/** DNS lookups behind an interface so verification is testable and swappable (e.g. DoH). */
interface DnsResolver
{
    /** @return list<string> TXT record strings published at $host (empty when none or on failure). */
    public function txt(string $host): array;
}
