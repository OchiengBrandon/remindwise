<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Tenancy\Actions\VerifyTenantDomain;
use App\Domain\Tenancy\Models\TenantDomain;
use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Re-checks pending custom domains so they verify without anyone pressing the button. */
#[Signature('remindwise:domains-verify')]
#[Description('Check DNS TXT records of custom domains that are not verified yet')]
final class VerifyDomainsCommand extends Command
{
    public function handle(VerifyTenantDomain $verify, CurrentTenant $current): int
    {
        $verified = 0;
        $current->withoutTenant(static function () use ($verify, &$verified): void {
            TenantDomain::acrossTenants()->whereNull('verified_at')->with('tenant')->chunkById(100, function ($domains) use ($verify, &$verified): void {
                foreach ($domains as $domain) {
                    $verified += $verify->handle($domain) ? 1 : 0;
                }
            });
        });

        $this->components->info(sprintf('%d domain(s) verified.', $verified));

        return self::SUCCESS;
    }
}
