<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Actions;

use App\Domain\Messaging\Models\Conversation;
use App\Domain\Messaging\Models\Message;
use App\Domain\Records\Models\Person;
use App\Models\User;
use App\Support\Clock\Clock;

/** Staff reply from the inbox (spec 08 §5.5): one SMS through the normal pipeline, thread marked read. */
final readonly class ReplyToConversation
{
    public function __construct(private QueueMessage $queue, private Clock $clock) {}

    public function handle(Conversation $conversation, ?string $body, ?string $templateKey, User $by): Message
    {
        $person = $conversation->party_type === 'person' ? Person::query()->find($conversation->party_id) : null;
        $message = $this->queue->handle([
            'person' => $person,
            'to' => $person instanceof Person ? null : $conversation->address,
            'body' => $body,
            'template_key' => $body === null ? $templateKey : null,
            'category' => 'transactional',
            'source_type' => 'inbox',
            'source_id' => $conversation->id,
        ]);

        $conversation->fill([
            'last_message_at' => $this->clock->now(),
            'unread_count' => 0,
            'assigned_user_id' => $conversation->assigned_user_id ?? $by->id,
        ])->save();

        return $message;
    }
}
