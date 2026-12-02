<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Messaging\Support\SmsDispatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('remindwise:outbox-dispatch')]
#[Description('Send messages that are due (spec 08 §6)')]
final class OutboxDispatchCommand extends Command
{
    public function handle(SmsDispatcher $dispatcher): int
    {
        $this->components->info($dispatcher->run().' message(s) handed to providers.');

        return self::SUCCESS;
    }
}
