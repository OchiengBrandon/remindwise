<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Actions;

use App\Domain\Messaging\Events\MessageReceived;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Support\KeywordHandler;
use App\Domain\Records\Models\Person;
use App\Support\Clock\Clock;
use App\Support\Crypto\BlindIndex;
use App\Support\Phone\PhoneNormalizer;
use Illuminate\Support\Facades\DB;

/**
 * Inbound SMS pipeline (spec 08 §6 step 6): normalise the sender, store the message (idempotent on
 * the provider's message id), attach it to the sender's conversation, run keyword handling and emit
 * `message.received`. Keyword-handled replies (confirm, opt-out/in) resolve the conversation; others
 * reopen it for staff.
 */
final readonly class ReceiveInbound
{
    /** Replies the system answers by itself; anything else waits for staff. */
    private const array SELF_SERVED = [KeywordHandler::CONFIRM, KeywordHandler::OPT_OUT, KeywordHandler::OPT_IN];

    public function __construct(private KeywordHandler $keywords, private Clock $clock) {}

    public function handle(ChannelProvider $provider, string $from, string $text, ?string $providerMessageId): ?Message
    {
        $phone = PhoneNormalizer::e164($from);
        $text = trim($text);
        if ($phone === null || $text === '') {
            return null;
        }
        $hash = BlindIndex::of($phone);
        $key = 'in:'.$provider->id.':'.($providerMessageId ?? hash('sha256', $hash.'|'.$text.'|'.$this->clock->now()->format('YmdHi')));
        if (Message::query()->where('idempotency_key', $key)->exists()) {
            return null;
        }

        $people = Person::query()->where('phone_primary_hash', $hash)->get();
        $person = $people->first();
        $now = $this->clock->now();

        return DB::transaction(function () use ($provider, $phone, $hash, $text, $providerMessageId, $key, $people, $person, $now): Message {
            $message = Message::query()->create([
                'branch_id' => $person?->branch_id,
                'channel' => 'sms',
                'direction' => 'inbound',
                'idempotency_key' => $key,
                'recipient_type' => $person instanceof Person ? 'person' : 'raw',
                'recipient_id' => $person?->id,
                'to_address' => $phone,
                'to_address_hash' => $hash,
                'category' => 'transactional',
                'source_type' => 'inbound',
                'body_rendered' => mb_substr($text, 0, 1600),
                'provider_id' => $provider->id,
                'status' => 'received',
                'scheduled_for' => $now,
                'delivered_at' => $now,
                'provider_message_id' => $providerMessageId,
            ]);

            $conversation = Conversation::query()->firstOrNew(['channel' => 'sms', 'address_hash' => $hash], ['address' => $phone, 'unread_count' => 0]);
            if ($person instanceof Person) {
                $conversation->party_type = 'person';
                $conversation->party_id = $person->id;
            }

            ['action' => $action, 'appointment' => $appointment] = $this->keywords->handle($people, $text);
            if ($action !== null) {
                $conversation->addLabels([$appointment === null && in_array($action, [KeywordHandler::CONFIRM, KeywordHandler::DECLINE, KeywordHandler::RESCHEDULE], true) ? 'no_appointment' : $action]);
            }

            $conversation->fill([
                'status' => in_array($action, self::SELF_SERVED, true) && ($action !== KeywordHandler::CONFIRM || $appointment !== null) && $conversation->status !== Conversation::OPEN
                    ? Conversation::RESOLVED
                    : Conversation::OPEN,
                'snoozed_until' => null,
                'last_message_at' => $now,
                'last_inbound_at' => $now,
                'unread_count' => $conversation->unread_count + 1,
            ])->save();

            event(new MessageReceived($message, $conversation, $action));

            return $message;
        });
    }
}
