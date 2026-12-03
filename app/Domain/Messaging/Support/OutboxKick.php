<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Domain\Email\Support\EmailDispatcher;
use App\Domain\Messaging\Jobs\DispatchDueMessages;
use App\Support\Facades\Settings;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Bus;

/**
 * Starts sending new messages. In a web request with `messaging.send_immediately` on, the send runs
 * right after the response has gone back to the browser, so staff don't wait and messages don't wait
 * for the next scheduler minute (on shared hosting that was up to 60 seconds). Elsewhere (queue jobs,
 * commands, the setting off) it queues the dispatch job as before. The minute scheduler still picks up
 * anything left over, and the dispatchers' locks stop two runs from sending the same message.
 */
final class OutboxKick
{
    private bool $scheduled = false;

    /** Set by the SendAfterResponse middleware while a web request is being handled. */
    private bool $inRequest = false;

    public function __construct(private readonly Application $app) {}

    public function enterRequest(): void
    {
        $this->inRequest = true;
    }

    public function leaveRequest(): void
    {
        $this->inRequest = false;
    }

    public function now(string $queue = 'sms'): void
    {
        if (! $this->inRequest || ! Settings::get('messaging.send_immediately')->bool()) {
            Bus::dispatch((new DispatchDueMessages)->onQueue($queue));

            return;
        }
        if ($this->scheduled) {
            return;
        }
        $this->scheduled = true;
        $this->app->terminating(function (): void {
            $this->scheduled = false;
            $this->inRequest = false;
            $this->app->make(SmsDispatcher::class)->run();
            $this->app->make(EmailDispatcher::class)->run();
        });
    }
}
