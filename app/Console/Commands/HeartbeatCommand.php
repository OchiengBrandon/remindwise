<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ops\Models\SystemHeartbeat;
use App\Support\Clock\Clock;
use App\Support\Runtime\RuntimeMode;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Writes the scheduler heartbeat every minute; System Health and `doctor` alert when it goes stale. */
#[Signature('remindwise:heartbeat')]
#[Description('Record that the scheduler is alive')]
final class HeartbeatCommand extends Command
{
    public function handle(Clock $clock): int
    {
        SystemHeartbeat::query()->updateOrCreate(['name' => SystemHeartbeat::SCHEDULER], [
            'beat_at' => $clock->now(),
            'meta' => [
                'host' => gethostname() ?: null,
                'runtime_mode' => RuntimeMode::current()->value,
                'php' => PHP_VERSION,
            ],
        ]);

        return self::SUCCESS;
    }
}
