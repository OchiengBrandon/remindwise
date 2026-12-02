<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Audit\Support\Audit;
use App\Domain\Tenancy\Contracts\DnsResolver;
use App\Domain\Tenancy\Models\TenantDomain;
use App\Support\Clock\Clock;

/** Checks the DNS TXT ownership record of a custom domain (spec 01 §4.3). */
final readonly class VerifyTenantDomain
{
    public function __construct(private DnsResolver $dns, private Clock $clock) {}

    public function handle(TenantDomain $domain): bool
    {
        $config = self::recordConfig();
        $found = in_array($domain->txtRecordValue($config['value_prefix']), $this->dns->txt($domain->txtRecordName($config['host_prefix'])), true);
        $wasVerified = $domain->isVerified();

        $domain->last_checked_at = $this->clock->now();
        if ($found && ! $wasVerified) {
            $domain->verified_at = $this->clock->now();
        }
        $domain->saveQuietly();

        if ($found && ! $wasVerified) {
            Audit::record('domain_verified', 'Custom domain verified', $domain, auth()->user(), new: ['domain' => $domain->domain], tenantId: $domain->tenant_id);
        }

        return $found || $wasVerified;
    }

    /** @return array{host_prefix: string, value_prefix: string} */
    public static function recordConfig(): array
    {
        return [
            'host_prefix' => config()->string('remindwise.tenancy.domain_verification.host_prefix'),
            'value_prefix' => config()->string('remindwise.tenancy.domain_verification.value_prefix'),
        ];
    }
}
