<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Jobs;

use App\Domain\Email\Support\EmailDispatcher;
use App\Domain\Messaging\Support\SmsDispatcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Immediate dispatch for "send now" messages; the minute scheduler catches anything else. */
final class DispatchDueMessages implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $uniqueFor = 60;

    public function handle(SmsDispatcher $sms, EmailDispatcher $email): void
    {
        $sms->run();
        $email->run();
    }
}
