<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Domain\Messaging\Events\MessageStatusChanged;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\MessageEvent;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;

/** Status changes shared by every channel's dispatcher: provider reports, failures with retry, timeline events. */
final readonly class OutboxRecorder
{
    public function __construct(private Clock $clock) {}

    /** Applies a delivery report to a message. */
    public function deliver(Message $message, string $status, string $raw, ?string $error): void
    {
        $now = $this->clock->now();
        $message->forceFill(array_filter([
            'status' => $status,
            'provider_status_raw' => $raw,
            'delivered_at' => $status === 'delivered' ? $now : null,
            'failed_at' => in_array($status, ['failed', 'rejected', 'expired'], true) ? $now : null,
            'last_error_code' => $error,
        ], static fn (mixed $v): bool => $v !== null))->save();
        $this->event($message, 'dlr', ['status' => $status, 'raw' => $raw, 'error' => $error]);
        event(new MessageStatusChanged($message));
    }

    /** Retries a retryable failure with the `messaging.retry.*` backoff, else marks the message failed. */
    public function fail(Message $message, string $code, string $error, bool $retryable): void
    {
        $attempts = $message->attempts + 1;
        $max = Settings::get('messaging.retry.max_attempts')->int();
        $backoff = Settings::get('messaging.retry.backoff')->array();

        if ($retryable && $attempts < $max) {
            $delay = (int) ($backoff[$attempts - 1] ?? end($backoff) ?: 60);
            $message->forceFill(['status' => 'queued', 'attempts' => $attempts, 'scheduled_for' => $this->clock->now()->addSeconds($delay), 'last_error_code' => $code, 'last_error_message' => mb_substr($error, 0, 500)])->save();
            $this->event($message, 'retry', ['code' => $code, 'error' => $error, 'in_seconds' => $delay]);

            return;
        }

        $message->forceFill(['status' => 'failed', 'attempts' => $attempts, 'failed_at' => $this->clock->now(), 'last_error_code' => $code, 'last_error_message' => mb_substr($error, 0, 500)])->save();
        $this->event($message, 'failed', ['code' => $code, 'error' => $error]);
        event(new MessageStatusChanged($message));
    }

    /** @param array<string, mixed> $data */
    public function event(Message $message, string $type, array $data = []): void
    {
        MessageEvent::query()->create(['message_id' => $message->id, 'type' => $type, 'at' => $this->clock->now(), 'data' => $data]);
    }
}
