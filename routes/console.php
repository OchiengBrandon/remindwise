<?php

declare(strict_types=1);

use App\Domain\Ops\Contracts\OpsSettings;
use App\Support\Runtime\RuntimeMode;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Schedule;

/*
| Scheduler (spec 20 §2) — one cron line runs `schedule:run` every minute in both runtime modes.
| Each module adds its own commands here as it lands; all of them run without overlapping, and on
| one server in vps mode.
*/

$vps = RuntimeMode::current() === RuntimeMode::Vps;
$guard = static fn (Event $event): Event => $vps ? $event->withoutOverlapping()->onOneServer() : $event->withoutOverlapping();

$ops = resolve(OpsSettings::class);

$guard(Schedule::command('remindwise:heartbeat')->everyMinute());

// Messaging and scheduling (spec 20 §2).
$guard(Schedule::command('remindwise:outbox-dispatch')->everyMinute());
$guard(Schedule::command('remindwise:no-show-sweep')->everyFiveMinutes());
$guard(Schedule::command('remindwise:date-triggers')->hourly());
$guard(Schedule::command('remindwise:schedule-triggers')->everyMinute());
$guard(Schedule::command('remindwise:integrations-run')->everyMinute());

// Custom domains awaiting their DNS TXT record verify on their own.
$guard(Schedule::command('remindwise:domains-verify')->hourly());
$guard(Schedule::command('remindwise:email-domains-check')->hourly());

// Housekeeping.
$guard(Schedule::command('queue:prune-failed', ['--hours' => $ops->failedJobsRetentionHours()])->daily());
$guard(Schedule::command('model:prune')->daily());
$guard(Schedule::command('queue:prune-batches', ['--hours' => $ops->batchesRetentionHours()])->daily());

if ($vps) {
    $guard(Schedule::command('horizon:snapshot')->everyFiveMinutes());
    $guard(Schedule::command('cache:prune-stale-tags')->hourly());
} else {
    // Shared hosting has no Supervisor: drain the database queue each minute (spec 20 §3).
    $guard(Schedule::command('queue:work', [
        'database',
        '--stop-when-empty',
        '--queue' => implode(',', config()->array('remindwise.queues')),
        '--max-time' => $ops->sharedWorkerMaxTime(),
        '--tries' => $ops->sharedWorkerTries(),
    ])->everyMinute());
}
