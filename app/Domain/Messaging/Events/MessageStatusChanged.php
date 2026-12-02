<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Events;

use App\Domain\Messaging\Models\Message;
use Illuminate\Foundation\Events\Dispatchable;

/** message.delivered / message.failed … (spec 08 §6 step 4). */
final class MessageStatusChanged
{
    use Dispatchable;

    public function __construct(public readonly Message $message) {}
}
