<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Events;

use App\Domain\Messaging\Models\Conversation;
use App\Domain\Messaging\Models\Message;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** message.received (spec 08 §6 step 6): an inbound message, with the keyword action taken (if any). */
final readonly class MessageReceived implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Message $message, public Conversation $conversation, public ?string $action) {}
}
