<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Email\Actions\CheckEmailDomain;
use App\Domain\Email\Models\EmailDomain;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Re-checks the DNS of every sending domain on the interval in `email.dns.recheck_hours` (spec 07 §2). */
#[Signature('remindwise:email-domains-check')]
#[Description('Re-check SPF, DKIM, DMARC and Return-Path records of email sending domains')]
final class EmailDomainsCheckCommand extends Command
{
    public function handle(CheckEmailDomain $check, CurrentTenant $current, Clock $clock): int
    {
        $cutoff = $clock->now()->subHours(max(1, Settings::get('email.dns.recheck_hours')->int()));
        $checked = 0;

        $tenantIds = $current->withoutTenant(static fn (): array => EmailDomain::acrossTenants()
            ->where(static fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', $cutoff))
            ->distinct()->pluck('tenant_id')->all());

        foreach (Tenant::query()->whereKey($tenantIds)->get() as $tenant) {
            $checked += (int) $current->runAs($tenant, static function () use ($check, $cutoff): int {
                $count = 0;
                EmailDomain::query()
                    ->where(static fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', $cutoff))
                    ->each(static function (EmailDomain $domain) use ($check, &$count): void {
                        $check->handle($domain);
                        $count++;
                    });

                return $count;
            });
        }

        $this->components->info(sprintf('%d sending domain(s) checked.', $checked));

        return self::SUCCESS;
    }
}
