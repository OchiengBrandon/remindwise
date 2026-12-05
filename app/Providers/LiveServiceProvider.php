<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Live\Support\LiveStamps;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\MessageEvent;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Live screens: marks a channel as changed whenever its data changes (see LiveStamps). */
final class LiveServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LiveStamps::class);
    }

    public function boot(): void
    {
        $stamps = fn (): LiveStamps => $this->app->make(LiveStamps::class);

        Message::saved(static function (Message $message) use ($stamps): void {
            $stamps()->bumpTenant($message->tenant_id, 'messages');
            if ($message->direction === 'inbound') {
                $stamps()->bumpTenant($message->tenant_id, 'inbox');
            }
        });
        MessageEvent::created(static fn (MessageEvent $event) => $stamps()->bumpTenant($event->tenant_id, 'messages'));
        ChannelProvider::saved(static function (ChannelProvider $provider) use ($stamps): void {
            if ($provider->wasChanged(['last_balance', 'last_balance_at', 'health_status']) || $provider->wasRecentlyCreated) {
                $stamps()->bumpTenant($provider->tenant_id, 'balance');
            }
        });
        Conversation::saved(static fn (Conversation $conversation) => $stamps()->bumpTenant($conversation->tenant_id, 'inbox'));
        DatabaseNotification::created(static fn (DatabaseNotification $n) => $stamps()->bumpUser(
            is_int($n->notifiable_id) || is_string($n->notifiable_id) ? $n->notifiable_id : null,
            'notifications',
        ));

        // Changes held back by the once-a-second limit are written when the work ends.
        $this->app->terminating(static fn () => $stamps()->flush());
        Event::listen(JobProcessed::class, static fn () => $stamps()->flush());
        Event::listen(CommandFinished::class, static fn () => $stamps()->flush());
    }
}
