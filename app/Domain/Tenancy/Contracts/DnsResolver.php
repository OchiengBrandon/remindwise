<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Contracts;

/** DNS lookups behind an interface so verification is testable and swappable (e.g. DoH). */
interface DnsResolver
{
    /** @return list<string> TXT record strings published at $host (empty when none or on failure). */
    public function txt(string $host): array;

    /** @return list<string> mail exchanger hosts for $host, lower-case without the trailing dot. */
    public function mx(string $host): array;

    /** @return list<string> CNAME targets for $host, lower-case without the trailing dot. */
    public function cname(string $host): array;
}
