<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Messaging\Support\ReminderPlanner;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Plans date-based reminders (recall due, birthdays) for every active workspace. */
#[Signature('remindwise:date-triggers')]
#[Description('Plan date-based reminders (recall, birthdays)')]
final class RemindersScanCommand extends Command
{
    public function handle(CurrentTenant $current, ReminderPlanner $planner): int
    {
        $total = 0;
        Tenant::query()->where('status', 'active')->each(function (Tenant $tenant) use ($current, $planner, &$total): void {
            try {
                $total += $current->runAs($tenant, fn (): int => $planner->scanDates());
            } catch (Throwable $e) {
                report($e);
            }
        });
        $this->components->info("{$total} reminder(s) planned.");

        return self::SUCCESS;
    }
}
