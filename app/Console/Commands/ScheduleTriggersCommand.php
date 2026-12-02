<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Messaging\Support\RecurringRunner;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Runs recurring schedules that are due (spec 20 §2 `remindwise:schedule-triggers`). */
#[Signature('remindwise:schedule-triggers')]
#[Description('Run due recurring message schedules')]
final class ScheduleTriggersCommand extends Command
{
    public function handle(CurrentTenant $current, RecurringRunner $runner): int
    {
        $total = 0;
        Tenant::query()->where('status', 'active')->each(function (Tenant $tenant) use ($current, $runner, &$total): void {
            try {
                $total += $current->runAs($tenant, fn (): int => $runner->runDue());
            } catch (Throwable $e) {
                report($e);
            }
        });
        $this->components->info("{$total} recurring message(s) queued.");

        return self::SUCCESS;
    }
}
